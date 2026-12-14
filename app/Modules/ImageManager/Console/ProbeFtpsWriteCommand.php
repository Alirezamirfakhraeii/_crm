<?php

declare(strict_types=1);
namespace App\Modules\ImageManager\Console;

use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class ProbeFtpsWriteCommand extends Command
{
    protected $signature = 'image-manager:probe-ftps-write';
    protected $description = 'Test verified FTPS writes in an isolated random directory';

    public function handle(): int
    {
        $c = config('filesystems.disks.product_ftp', []);
        $dir = 'asa-crm-probe-'.bin2hex(random_bytes(16));
        $created = false;
        try {
            if (!extension_loaded('curl') || empty($c['ssl']) || empty($c['username']) || empty($c['password'])) {
                throw new RuntimeException('cURL and FTPS configuration required.');
            }
            $host = (string) ($c['host'] ?? '');
            if (!preg_match('/\A[a-zA-Z0-9.-]+\z/', $host)) { throw new RuntimeException('Invalid host'); }
            $root = '/'.trim((string) ($c['root'] ?? ''), '/');
            if ($root === '/' || preg_match('/[\r\n]/', $root)) { throw new RuntimeException('Explicit safe root required'); }
            $base = 'ftp://'.$host.':'.(int)($c['port'] ?? 21).'/'.implode('/', array_map('rawurlencode', explode('/', $root))).'/';
            $run = function (string $url, array $extra = []) use ($c): string {
                $h = curl_init($url);
                try {
                    curl_setopt_array($h, $extra + [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERNAME => $c['username'], CURLOPT_PASSWORD => $c['password'], CURLOPT_USE_SSL => CURLUSESSL_ALL, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 60, CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true, CURLOPT_FTP_SKIP_PASV_IP => false]);
                    $result = curl_exec($h);
                    if ($result === false) { throw new RuntimeException('FTPS: '.curl_error($h)); }
                    return (string) $result;
                } finally { curl_close($h); }
            };
            $run($base, [CURLOPT_NOBODY => true, CURLOPT_QUOTE => ['MKD '.$root.'/'.$dir]]);
            $created = true;
            $this->info('PASS: verified TLS and isolated directory created');
            $payload = random_bytes(4096);
            $stream = fopen('php://temp', 'w+b');
            try {
                fwrite($stream, $payload); rewind($stream);
                $run($base.$dir.'/probe.bin', [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $stream, CURLOPT_INFILESIZE => strlen($payload)]);
            } finally { fclose($stream); }
            if (!hash_equals(hash('sha256', $payload), hash('sha256', $run($base.$dir.'/probe.bin')))) { throw new RuntimeException('Upload checksum mismatch'); }
            $this->info('PASS: upload and SHA256');
            $path = $root.'/'.$dir.'/';
            $run($base, [CURLOPT_NOBODY => true, CURLOPT_QUOTE => ['RNFR '.$path.'probe.bin', 'RNTO '.$path.'renamed.bin']]);
            if (!hash_equals(hash('sha256', $payload), hash('sha256', $run($base.$dir.'/renamed.bin')))) { throw new RuntimeException('Rename checksum mismatch'); }
            $this->info('PASS: rename and SHA256');
            $run($base, [CURLOPT_NOBODY => true, CURLOPT_QUOTE => ['DELE '.$path.'renamed.bin', 'RMD '.$root.'/'.$dir]]);
            $this->info('PASS: delete and remove test directory');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            $this->warn('If present, inspect only this test directory: '.$dir.'. No automatic cleanup after failure.');
            return self::FAILURE;
        }
    }
}
