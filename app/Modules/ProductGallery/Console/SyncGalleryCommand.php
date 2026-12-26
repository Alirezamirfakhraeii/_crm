<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Console;

use App\Modules\ProductGallery\Application\SyncGallery;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** فرمان فقط orchestration و نمایش نتیجه دارد؛ منطق همگام‌سازی در Application قرار دارد. */
final class SyncGalleryCommand extends Command
{
    protected $signature = 'gallery:sync
        {--from-file= : Private newline-separated filename list}
        {--from-dir= : Local image directory}
        {--from-manifest : Reuse the current image listing without FTPS}
        {--categories-file= : Optional private catalog metadata JSON}
        {--dry-run : Validate only; do not replace the manifest}';
    protected $description = 'Refresh the public product gallery using a verified read-only listing';

    public function handle(SyncGallery $sync): int
    {
        try {
            $result = $sync->execute(
                $this->option('from-file'),
                $this->option('from-dir'),
                (bool) $this->option('from-manifest'),
                $this->option('categories-file'),
                (bool) $this->option('dry-run'),
            );
            $this->table(['Images', 'Named', 'Categorized'], [array_values($result)]);
            $this->info($this->option('dry-run') ? 'Dry run; manifest unchanged.' : 'Gallery manifest updated. No FTP writes.');
            return self::SUCCESS;
        } catch (RuntimeException $e) {
            // خطاهای Laravel/DB ممکن است اطلاعات پیکربندی داشته باشند؛ فقط پیام خطای کنترل‌شده خودمان.
            $this->error($e::class === RuntimeException::class ? $e->getMessage() : 'Gallery sync failed; existing manifest preserved.');
            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Gallery sync failed; existing manifest preserved.');
            return self::FAILURE;
        }
    }
}
