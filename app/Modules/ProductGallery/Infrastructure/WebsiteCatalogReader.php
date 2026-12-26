<?php

declare(strict_types=1);

namespace App\Modules\ProductGallery\Infrastructure;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * اتصال فقط خواندنی به دیتابیس مستقل سایت.
 * نه Modelهای سایت وارد CRM می‌شوند، نه داده‌ای روی دیتابیس سایت تغییر می‌کند.
 */
final class WebsiteCatalogReader
{
    private const PIVOTS = ['category_product', 'product_category', 'product_categories', 'category_products'];
    private const STATUS = ['status', 'active', 'published', 'is_published', 'is_active', 'is_visible', 'is_enabled', 'visibility', 'enabled', 'visible'];

    private function connection(): Connection
    {
        if (!config('product-gallery.site.enabled')
            || trim((string) config('database.connections.gallery_site.database')) === ''
            || trim((string) config('database.connections.gallery_site.username')) === '') {
            throw new RuntimeException('Configure the separate read-only gallery_site connection first.');
        }

        return DB::connection('gallery_site');
    }

    /** فقط نام ستون و مقادیر وضعیت؛ هیچ رکورد کامل، اعتبارنامه یا اطلاعات مشتری نمایش داده نمی‌شود. */
    public function inspect(array $options): array
    {
        $db = $this->connection();
        $schema = $db->getSchemaBuilder();
        [$products, $categories, $pivots] = $this->tables($options);
        $result = [];
        foreach (array_unique([$products, $categories, ...$pivots]) as $table) {
            if (!$schema->hasTable($table)) {
                continue;
            }
            $columns = $schema->getColumnListing($table);
            $result[$table] = ['columns' => $columns, 'statuses' => []];
            if (in_array($table, [$products, $categories], true)) {
                foreach (array_intersect(self::STATUS, $columns) as $column) {
                    $result[$table]['statuses'][$column] = $db->table($table)->select($column)->distinct()->limit(12)->pluck($column)->all();
                }
            }
        }
        return $result;
    }

    /** یک Query برای کاتالوگ؛ بدون حلقه درخواست دیتابیس برای تک تک محصولات. */
    public function read(array $options): array
    {
        $db = $this->connection();
        $schema = $db->getSchemaBuilder();
        [$products, $categories, $candidates] = $this->tables($options);
        if (!$schema->hasTable($products) || !$schema->hasTable($categories)) {
            throw new RuntimeException('Product/category tables missing. Use gallery:catalog --inspect.');
        }
        $pc = $schema->getColumnListing($products);
        $cc = $schema->getColumnListing($categories);
        if (!in_array('id', $pc, true) || !in_array('id', $cc, true)) {
            throw new RuntimeException('Expected id primary keys.');
        }

        $code = $this->choose($pc, $options['code-column'] ?? null, ['code', 'product_code', 'sku'], 'code-column');
        $name = $this->choose($pc, $options['name-column'] ?? null, ['name', 'title'], 'name-column');
        $categoryName = $this->choose($cc, $options['category-name-column'] ?? null, ['name', 'title'], 'category-name-column');
        $productVisibility = $this->visibility($pc, $options['product-status'] ?? null, 'product-status');
        $categoryVisibility = $this->visibility($cc, $options['category-status'] ?? null, 'category-status');

        $query = $db->table($products.' as p');
        $this->applyConditions($query, 'p', $productVisibility);
        $joinColumn = $this->joinRelation($db, $query, $pc, $candidates, $options);
        $query->leftJoin($categories.' as c', function ($join) use ($joinColumn, $categoryVisibility) {
            $join->on('c.id', '=', $joinColumn);
            $this->applyConditions($join, 'c', $categoryVisibility);
        })->whereNotNull('p.'.$code)->select([
            'p.'.$code.' as product_code',
            'p.'.$name.' as product_name',
            'c.'.$categoryName.' as category_name',
        ]);

        return $this->collect($query);
    }

    private function tables(array $options): array
    {
        $pivots = self::PIVOTS;
        if (isset($options['pivot-table'])) {
            $pivots[] = $this->identifier($options['pivot-table']);
        }
        return [
            $this->identifier($options['product-table'] ?? 'products'),
            $this->identifier($options['category-table'] ?? 'categories'),
            $pivots,
        ];
    }

    private function identifier(string $value): string
    {
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,62}\z/', $value)) {
            throw new RuntimeException('Invalid table or column identifier.');
        }
        return $value;
    }

    private function choose(array $columns, ?string $explicit, array $candidates, string $option): string
    {
        if ($explicit !== null) {
            if (!in_array($this->identifier($explicit), $columns, true)) {
                throw new RuntimeException("Column not found for --$option.");
            }
            return $explicit;
        }
        $matches = array_values(array_intersect($candidates, $columns));
        if (count($matches) !== 1) {
            throw new RuntimeException("Specify --$option; candidates: ".implode(', ', $matches ?: $candidates));
        }
        return $matches[0];
    }

    /** وضعیت انتشار مبهم را حدس نمی‌زنیم؛ ردیف حذف‌شده همیشه کنار گذاشته می‌شود. */
    private function visibility(array $columns, ?string $setting, string $option): array
    {
        $conditions = [];
        if (in_array('deleted_at', $columns, true)) {
            $conditions[] = ['deleted_at', 'null', null];
        }
        $hasFlag = false;
        foreach (['is_published', 'is_active', 'is_visible'] as $column) {
            if (in_array($column, $columns, true)) {
                $conditions[] = [$column, '=', true];
                $hasFlag = true;
            }
        }
        if (in_array('published_at', $columns, true)) {
            $conditions[] = ['published_at', 'notnull', null];
            $conditions[] = ['published_at', '<=', date('Y-m-d H:i:s')];
            $hasFlag = true;
        }
        if ($setting !== null && $setting !== 'none') {
            if (!preg_match('/\A([A-Za-z_][A-Za-z0-9_]*):([A-Za-z0-9_-]+)\z/', $setting, $m)
                || !in_array($m[1], $columns, true)) {
                throw new RuntimeException("Invalid --$option. Use confirmed column:value.");
            }
            $conditions[] = [$m[1], '=', $m[2]];
        } elseif ($setting === null && (!$hasFlag || array_intersect(['status', 'active', 'published', 'is_enabled', 'visibility', 'enabled', 'visible'], $columns))) {
            // none فقط تأیید صریح اپراتور برای جدول بدون شرط انتشار اضافی است.
            throw new RuntimeException("Confirm visibility with --$option=column:value (or none after inspection).");
        }
        return $conditions;
    }

    private function applyConditions(Builder $query, string $alias, array $conditions): void
    {
        foreach ($conditions as [$column, $operator, $value]) {
            $column = $alias.'.'.$column;
            if ($operator === 'null') {
                $query->whereNull($column);
            } elseif ($operator === 'notnull') {
                $query->whereNotNull($column);
            } else {
                $query->where($column, $operator, $value);
            }
        }
    }

    /** رابطه مستقیم یا pivot واقعی؛ در صورت ابهام اپراتور باید مدل ارتباط را تعیین کند. */
    private function joinRelation(Connection $db, Builder $query, array $columns, array $candidates, array $options): string
    {
        $schema = $db->getSchemaBuilder();
        $direct = $this->identifier($options['product-category-column'] ?? 'category_id');
        $pivotProduct = $this->identifier($options['pivot-product-column'] ?? 'product_id');
        $pivotCategory = $this->identifier($options['pivot-category-column'] ?? 'category_id');
        $hasDirect = in_array($direct, $columns, true);
        $pivots = [];
        foreach (array_unique($candidates) as $table) {
            if ($schema->hasTable($table)) {
                $cols = $schema->getColumnListing($table);
                if (in_array($pivotProduct, $cols, true) && in_array($pivotCategory, $cols, true)) {
                    $pivots[$table] = $cols;
                }
            }
        }

        $pivot = $options['pivot-table'] ?? null;
        $relation = $options['relation'] ?? match (true) {
            $pivot !== null => 'pivot',
            $hasDirect && count($pivots) === 0 => 'direct',
            !$hasDirect && count($pivots) === 1 => 'pivot',
            default => null,
        };
        if ($relation === 'direct' && $hasDirect) {
            return 'p.'.$direct;
        }
        if ($relation !== 'pivot') {
            throw new RuntimeException('Category relation ambiguous or unsupported; specify --relation=direct|pivot.');
        }
        $pivot ??= count($pivots) === 1 ? array_key_first($pivots) : null;
        if ($pivot === null || !isset($pivots[$pivot])) {
            throw new RuntimeException('Specify a valid --pivot-table.');
        }
        if (array_intersect(['model_type', 'product_type', 'categorizable_type', 'categoryable_type', 'morph_type'], $pivots[$pivot])) {
            throw new RuntimeException('Polymorphic relation needs a confirmed mapping.');
        }
        $query->leftJoin($pivot.' as pc', static function ($join) use ($pivotProduct, $pivots, $pivot) {
            $join->on('pc.'.$pivotProduct, '=', 'p.id');
            if (in_array('deleted_at', $pivots[$pivot], true)) {
                $join->whereNull('pc.deleted_at');
            }
        });
        return 'pc.'.$pivotCategory;
    }

    /** ادغام نام/دسته بر اساس کد؛ داده مبهم یا نام JSON چندزبانه منتشر نمی‌شود. */
    private function collect(Builder $query): array
    {
        $map = [];
        $conflicting = [];
        $total = 0;
        $invalid = 0;
        foreach ($query->limit(500001)->cursor() as $row) {
            if (++$total > 500000) {
                throw new RuntimeException('Catalog result too large.');
            }
            $raw = $row->product_code;
            $code = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
            $name = $this->publicLabel($row->product_name, 1200);
            if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $code) || $name === null) {
                $invalid++;
                continue;
            }
            $key = 'code:'.$code;
            if (isset($conflicting[$key])) {
                continue;
            }
            if (isset($map[$key]) && $map[$key]['name'] !== $name) {
                unset($map[$key]);
                $conflicting[$key] = true;
                continue;
            }
            $map[$key] ??= ['code' => $code, 'name' => $name, 'categories' => []];
            $category = $this->publicLabel($row->category_name, 400);
            if ($category !== null && $category !== '__uncategorized__' && !in_array($category, $map[$key]['categories'], true)) {
                $map[$key]['categories'][] = $category;
            }
            if (count($map) > 100000 || count($map[$key]['categories']) > 30) {
                throw new RuntimeException('Catalog metadata limit exceeded.');
            }
        }
        if ($map === []) {
            throw new RuntimeException('No valid public catalog rows; previous metadata preserved.');
        }
        foreach ($map as &$row) {
            sort($row['categories'], SORT_STRING);
        }
        unset($row);
        ksort($map, SORT_STRING);
        return ['rows' => array_values($map), 'conflicting' => count($conflicting), 'invalid' => $invalid];
    }

    private function publicLabel(mixed $value, int $maxBytes): ?string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > $maxBytes
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return null;
        }
        $value = trim($value);
        return str_starts_with($value, '{') || str_starts_with($value, '[') ? null : $value;
    }
}
