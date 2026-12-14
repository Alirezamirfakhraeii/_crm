<?php

declare(strict_types=1);
namespace App\Modules\ImageManager\Infrastructure\Storage;

use League\Flysystem\{FilesystemAdapter, Config, FileAttributes, UnableToCheckFileExistence};
use RuntimeException;

/** Flat image library. Every request has a new verified explicit FTPS session. */
final class VerifiedFtpsAdapter implements FilesystemAdapter
{
    private string $root;
    private string $base;
    public function __construct(private array $c) {
        $host = $c['host'] ?? '';
        $this->root = '/'.trim((string)($c['root'] ?? ''), '/');
        if (!extension_loaded('curl') || empty($c['ssl']) || empty($c['passive']) || empty($c['username']) || empty($c['password']) || !preg_match('/\A[a-zA-Z0-9.-]+\z/', $host) || !preg_match('~\A/(?:[A-Za-z0-9_.-]+/)*images\z~', $this->root) || in_array('..', explode('/', $this->root), true)) throw new RuntimeException('Invalid verified FTPS configuration; root must be images.');
        $this->base = 'ftp://'.$host.':'.(int)($c['port'] ?? 21).'/'.implode('/', array_map('rawurlencode', explode('/', $this->root))).'/';
    }
    private function name(string $p): string {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\.webp\z/i', $p)) throw new RuntimeException('Unsupported image path');
        return $p;
    }
    private function run(string $p = '', array $opts = []): string {
        $h = curl_init($this->base.rawurlencode($p));
        try {
            curl_setopt_array($h, $opts + [CURLOPT_RETURNTRANSFER=>true, CURLOPT_USERNAME=>$this->c['username'], CURLOPT_PASSWORD=>$this->c['password'], CURLOPT_USE_SSL=>CURLUSESSL_ALL, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>60, CURLOPT_FRESH_CONNECT=>true, CURLOPT_FORBID_REUSE=>true, CURLOPT_FTP_SKIP_PASV_IP=>true]);
            $r = curl_exec($h);
            if ($r === false) throw new RuntimeException('FTPS: '.curl_error($h));
            return (string)$r;
        } finally { curl_close($h); }
    }
    public function names(): array {
        $lines = preg_split('/\r?\n/', $this->run('', [CURLOPT_DIRLISTONLY=>true]));
        return array_values(array_unique(array_filter($lines, fn($n)=>preg_match('/\A[A-Za-z0-9_-]{1,100}\.webp\z/i', $n))));
    }
    public function fileExists(string $path): bool { return in_array($this->name($path), $this->names(), true); }
    public function directoryExists(string $path): bool { return $path === ''; }
    private function writable(): void { if (empty($this->c['writes_enabled'])) throw new RuntimeException('FTPS writes disabled; enable only after verified probe and exclusive writer coordination.'); }
    private function quote(array $commands): void { $this->run('', [CURLOPT_NOBODY=>true, CURLOPT_QUOTE=>$commands]); }
    public function write(string $path, string $contents, Config $config): void { $s=fopen('php://temp','w+b'); try { fwrite($s,$contents); rewind($s); $this->writeStream($path,$s,$config); } finally { fclose($s); } }
    public function writeStream(string $path, $contents, Config $config): void {
        $this->writable(); $path=$this->name($path);
        $tmp='asa-tmp-'.bin2hex(random_bytes(16)).'.webp';
        $s=tmpfile(); if (!$s) throw new RuntimeException('Temporary file failed');
        try {
            if (stream_copy_to_stream($contents,$s) === false) throw new RuntimeException('Stream copy failed');
            $size=ftell($s); rewind($s); $hash=hash_init('sha256'); hash_update_stream($hash,$s); $expected=hash_final($hash); rewind($s);
            $this->run($tmp,[CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$s,CURLOPT_INFILESIZE=>$size]);
            if (!hash_equals($expected,hash('sha256',$this->read($tmp)))) throw new RuntimeException('Temporary upload checksum mismatch: '.$tmp);
            $this->quote(['RNFR '.$this->root.'/'.$tmp,'RNTO '.$this->root.'/'.$path]);
        } finally { fclose($s); }
    }
    public function read(string $path): string { $s=$this->readStream($path); try { return stream_get_contents($s); } finally { fclose($s); } }
    public function readStream(string $path) { $s=tmpfile(); if (!$s) throw new RuntimeException('Temporary file failed'); try { $this->run($this->name($path),[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FILE=>$s]); rewind($s); return $s; } catch (\Throwable $e) { fclose($s); throw $e; } }
    public function delete(string $path): void { $this->writable(); $this->quote(['DELE '.$this->root.'/'.$this->name($path)]); }
    public function copy(string $source, string $destination, Config $config): void { if ($this->fileExists($destination)) throw new RuntimeException('Destination exists'); $s=$this->readStream($source); try { $this->writeStream($destination,$s,$config); } finally { fclose($s); } }
    public function move(string $source, string $destination, Config $config): void { $this->writable(); if ($this->fileExists($destination)) throw new RuntimeException('Destination exists'); $this->quote(['RNFR '.$this->root.'/'.$this->name($source),'RNTO '.$this->root.'/'.$this->name($destination)]); }
    public function listContents(string $path, bool $deep): iterable { if ($path !== '') throw new RuntimeException('Flat library only'); foreach ($this->names() as $n) if (!str_starts_with($n,'asa-tmp-')) yield new FileAttributes($n); }
    public function fileSize(string $path): FileAttributes { $s=$this->readStream($path); try { return new FileAttributes($path,fstat($s)['size']); } finally { fclose($s); } }
    public function mimeType(string $path): FileAttributes { return new FileAttributes($this->name($path),null,null,null,'image/webp'); }
    public function visibility(string $path): FileAttributes { return new FileAttributes($this->name($path),null,'public'); }
    public function lastModified(string $path): FileAttributes { throw new RuntimeException('Timestamp unsupported'); }
    public function setVisibility(string $path,string $visibility): void { throw new RuntimeException('Visibility changes unsupported'); }
    public function createDirectory(string $path,Config $config): void { throw new RuntimeException('Flat library only'); }
    public function deleteDirectory(string $path): void { throw new RuntimeException('Directory deletion forbidden'); }
}
