<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Console;

use App\Modules\ImageManager\Infrastructure\Storage\FreshFtpsClient;
use Illuminate\Console\Command;
use Throwable;

final class ProbeFtpsCommand extends Command
{
    protected $signature = 'image-manager:probe-ftps {filename=2166-3-B.webp} {--accept-unverified-tls : Allow native PHP FTPS for this diagnostic only}';
    protected $description = 'Read-only FTPS listing and repeat download integrity check';

    public function handle(): int
    {
        if (!$this->option('accept-unverified-tls')) {
            $this->error('Native PHP FTPS does not verify the peer certificate. Explicit diagnostic consent required.');
            return self::FAILURE;
        }
        try {
            $client = new FreshFtpsClient(config('filesystems.disks.product_ftp', []));
            $name = (string) $this->argument('filename');
            $entries = $client->listing();
            $this->info('MLSD files: '.count($entries));
            if (!in_array($name, array_column($entries, 'name'), true)) {
                $this->error('Exact filename not found in configured root. Check root and case.');
                return self::FAILURE;
            }
            $a = $client->checksum($name);
            $b = $client->checksum($name);
            if (!hash_equals($a, $b)) { $this->error('Repeated download checksum mismatch.'); return self::FAILURE; }
            $this->info('SHA256: '.$a);
            $this->info('PASS: listing and two independent FTPS downloads. No remote writes.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
