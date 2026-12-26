<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Infrastructure;

use RuntimeException;

/** فهرست تمام فرمت‌های تصویر با FTPS معتبر؛ هیچ دستور آپلود، حذف یا تغییر از راه دور ندارد. */
final class FtpsImageListing
{
    public function read(): array
    {
        $c = config('filesystems.disks.product_ftp', []);
        $host = (string) ($c['host'] ?? '');
        $port = filter_var($c['port'] ?? 21, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $root = '/'.trim((string) ($c['root'] ?? ''), '/');
        if (!extension_loaded('curl') || empty($c['ssl']) || empty($c['passive'])
            || empty($c['username']) || empty($c['password'])
            || !preg_match('/\A[A-Za-z0-9.-]+\z/', $host) || $port === false
            || !preg_match('~\A/(?:[A-Za-z0-9_.-]+/)*images\z~', $root)
            || array_intersect(['.', '..'], explode('/', $root))) {
            throw new RuntimeException('Valid passive FTPS configuration and images root required.');
        }

        $url = 'ftp://'.$host.':'.$port.'/'.implode('/', array_map('rawurlencode', explode('/', $root))).'/';
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Cannot initialize FTPS.');
        }
        $data = '';
        try {
            curl_setopt_array($curl, [
                CURLOPT_USERNAME => $c['username'],
                CURLOPT_PASSWORD => $c['password'],
                CURLOPT_USE_SSL => CURLUSESSL_ALL,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_DIRLISTONLY => true,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_FTP_SKIP_PASV_IP => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$data): int {
                    if (strlen($data) + strlen($chunk) > 10 * 1024 * 1024) {
                        return 0;
                    }
                    $data .= $chunk;
                    return strlen($chunk);
                },
            ]);
            if (curl_exec($curl) === false) {
                // عمداً URL/credential یا متن خام خطای شبکه را چاپ نمی‌کنیم.
                throw new RuntimeException('Verified FTPS listing failed (curl '.curl_errno($curl).').');
            }
        } finally {
            curl_close($curl);
        }

        return preg_split('/\r\n|\n|\r/', $data) ?: [];
    }
}
