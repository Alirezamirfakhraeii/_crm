<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Storage;

use RuntimeException;

/** Isolated diagnostic client. Native PHP FTPS does not verify peer certificates. */
final class FreshFtpsClient
{
    public function __construct(private readonly array $config) {}

    private function session(callable $operation): mixed
    {
        $c = $this->config;
        if (!extension_loaded('ftp') || empty($c['ssl']) || empty($c['host']) || empty($c['username']) || empty($c['password'])) {
            throw new RuntimeException('FTPS configuration or extension missing.');
        }
        $conn = @ftp_ssl_connect($c['host'], (int) ($c['port'] ?? 21), (int) ($c['timeout'] ?? 30));
        if ($conn === false) { throw new RuntimeException('FTPS connection failed.'); }
        try {
            if (!@ftp_login($conn, $c['username'], $c['password'])) { throw new RuntimeException('FTPS login failed.'); }
            if (defined('FTP_USEPASVADDRESS')) { ftp_set_option($conn, FTP_USEPASVADDRESS, true); }
            if (!@ftp_pasv($conn, (bool) ($c['passive'] ?? true))) { throw new RuntimeException('Passive mode failed.'); }
            if (!@ftp_chdir($conn, $c['root'] ?? '/')) { throw new RuntimeException('FTPS root unavailable.'); }
            return $operation($conn);
        } finally { @ftp_close($conn); }
    }

    private function name(string $name): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]+\.webp\z/D', $name)) { throw new RuntimeException('Invalid WebP filename.'); }
        return $name;
    }

    public function listing(): array
    {
        return $this->session(function ($conn): array {
            $entries = @ftp_mlsd($conn, '.');
            if (!is_array($entries)) { throw new RuntimeException('MLSD failed; no absence inferred.'); }
            return array_values(array_filter($entries, static fn ($e) => ($e['type'] ?? '') === 'file'));
        });
    }

    public function checksum(string $name): string
    {
        $name = $this->name($name);
        $stream = tmpfile();
        if ($stream === false) { throw new RuntimeException('Temporary file unavailable.'); }
        try {
            $this->session(function ($conn) use ($name, $stream): void {
                if (!@ftp_fget($conn, $stream, $name, FTP_BINARY)) { throw new RuntimeException('FTPS download failed.'); }
            });
            rewind($stream);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            return hash_final($hash);
        } finally { fclose($stream); }
    }
}
