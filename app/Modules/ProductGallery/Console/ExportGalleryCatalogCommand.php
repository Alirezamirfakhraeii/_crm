<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Console;

use App\Modules\ProductGallery\Application\ExportGalleryCatalog;
use App\Modules\ProductGallery\Infrastructure\WebsiteCatalogReader;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** فرمان مدیریتی محلی، بدون ایجاد endpoint عمومی برای خواندن دیتابیس سایت. */
final class ExportGalleryCatalogCommand extends Command
{
    protected $signature = 'gallery:catalog
        {--inspect : Inspect table/column mapping and visibility values only}
        {--dry-run : Validate export without saving metadata}
        {--product-table=}
        {--category-table=}
        {--code-column=}
        {--name-column=}
        {--category-name-column=}
        {--relation= : direct or pivot}
        {--pivot-table=}
        {--product-category-column=}
        {--pivot-product-column=}
        {--pivot-category-column=}
        {--product-status= : Confirmed column:value or none}
        {--category-status= : Confirmed column:value or none}';
    protected $description = 'Read public catalog names and categories using the optional website connection';

    public function handle(WebsiteCatalogReader $reader, ExportGalleryCatalog $export): int
    {
        $keys = [
            'product-table', 'category-table', 'code-column', 'name-column', 'category-name-column',
            'relation', 'pivot-table', 'product-category-column', 'pivot-product-column',
            'pivot-category-column', 'product-status', 'category-status',
        ];
        $options = array_intersect_key($this->options(), array_flip($keys));
        try {
            if ($this->option('inspect')) {
                foreach ($reader->inspect($options) as $table => $data) {
                    $this->line($table.': '.implode(', ', $data['columns']));
                    foreach ($data['statuses'] as $column => $values) {
                        $this->line('  '.$column.': '.json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                    }
                }
                return self::SUCCESS;
            }
            $result = $export->execute($options, (bool) $this->option('dry-run'));
            $this->table(['Codes', 'Conflicting', 'Invalid rows'], [array_values($result)]);
            $this->info($this->option('dry-run') ? 'Dry run; metadata unchanged.' : 'Private catalog metadata updated. No website database writes.');
            return self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error($e::class === RuntimeException::class ? $e->getMessage() : 'Catalog read failed; check the separate connection and mapping.');
            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Catalog read failed; previous metadata preserved.');
            return self::FAILURE;
        }
    }
}
