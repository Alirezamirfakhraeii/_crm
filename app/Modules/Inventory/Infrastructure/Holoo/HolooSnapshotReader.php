<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Holoo;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Normalizes only the documented MainGroup, SideGroup and Product fields.
 * This reader performs no network requests and never writes to Holoo.
 */
final class HolooSnapshotReader
{
    /** @return array<string, mixed> */
    public function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > 50 * 1024 * 1024) {
            throw new InvalidArgumentException('Snapshot must be a readable JSON file of at most 50 MiB.');
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException('Cannot read snapshot.');
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Invalid snapshot.');
        }

        return $this->normalize($data, hash('sha256', $raw));
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function normalize(array $data, string $hash): array
    {
        if (($data['full_snapshot'] ?? null) !== true) {
            throw new InvalidArgumentException('A complete snapshot is required; partial or paginated responses are not accepted.');
        }
        $system = $data['system'] ?? null;
        if (!in_array($system, ['holoo', 'demo'], true)) {
            throw new InvalidArgumentException('Invalid source system.');
        }
        $instance = $this->requiredText($data['instance_key'] ?? null, 100, 'instance_key');
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $instance)) {
            throw new InvalidArgumentException('Invalid instance_key.');
        }
        $name = $this->requiredText($data['connection_name'] ?? null, 255, 'connection_name');
        $time = $data['captured_at'] ?? null;
        if (!is_string($time) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\z/', $time)) {
            throw new InvalidArgumentException('captured_at must include an ISO-8601 timezone.');
        }
        $observed = CarbonImmutable::parse($time)->utc();
        if ($observed->greaterThan(now()->addMinutes(5))) {
            throw new InvalidArgumentException('The snapshot timestamp is in the future.');
        }

        $groups = $this->rows($data['mainGroup'] ?? null, 'mainGroup');
        $sideGroups = $this->rows($data['sideGroup'] ?? null, 'sideGroup');
        $productGroups = $data['productsByWarehouse'] ?? null;
        $totalCodes = $data['stock_warehouse_codes'] ?? null;
        $priceCode = $data['price_reference_warehouse_code'] ?? null;
        if ($groups === [] || !is_array($productGroups) || !is_array($totalCodes)
            || !array_is_list($totalCodes) || !is_string($priceCode)) {
            throw new InvalidArgumentException('Missing groups, per-warehouse rows or explicit stock/price policy.');
        }

        $warehouses = [];
        foreach ($groups as $row) {
            $code = $this->requiredText($row['ErpCode'] ?? null, 191, 'MainGroup.ErpCode');
            if (isset($warehouses[$code])) {
                throw new InvalidArgumentException('Duplicate MainGroup.ErpCode.');
            }
            $warehouses[$code] = [
                'external_erp_code' => $code,
                'name' => $this->requiredText($row['Name'] ?? null, 255, 'MainGroup.Name'),
                'include_in_total' => in_array($code, $totalCodes, true),
                'is_price_reference' => $code === $priceCode,
                'categories' => [],
                'items' => [],
            ];
        }
        foreach ($totalCodes as $code) {
            if (!is_string($code) || !isset($warehouses[$code])) {
                throw new InvalidArgumentException('Unknown warehouse in stock policy.');
            }
        }
        if (!isset($warehouses[$priceCode]) || count($productGroups) !== count($warehouses)) {
            throw new InvalidArgumentException('Invalid reference warehouse or missing product group.');
        }

        foreach ($sideGroups as $row) {
            $group = $this->requiredText($row['MainErpCode'] ?? $row['MainGroupErpcode'] ?? null, 191, 'SideGroup.MainErpCode');
            $code = $this->requiredText($row['ErpCode'] ?? null, 191, 'SideGroup.ErpCode');
            if (!isset($warehouses[$group]) || isset($warehouses[$group]['categories'][$code])) {
                throw new InvalidArgumentException('Unknown warehouse or duplicate side group.');
            }
            $warehouses[$group]['categories'][$code] = [
                'external_erp_code' => $code,
                'name' => $this->requiredText($row['Name'] ?? null, 255, 'SideGroup.Name'),
            ];
        }

        $productCount = 0;
        $duplicates = 0;
        $products = [];
        // Process the price authority first so new catalog names come from that group if available.
        $ordered = [$priceCode => $warehouses[$priceCode]] + $warehouses;
        foreach ($ordered as $group => $warehouse) {
            $codes = [];
            $identities = [];
            foreach ($this->rows($productGroups[$group] ?? null, 'productsByWarehouse') as $row) {
                if (($row['MainGroupErpCode'] ?? null) !== $warehouse['external_erp_code']) {
                    throw new InvalidArgumentException('Product is in the wrong warehouse.');
                }
                $erp = $this->requiredText($row['ErpCode'] ?? null, 191, 'Product.ErpCode');
                $code = $this->requiredText($row['Code'] ?? null, 100, 'Product.Code');
                $productName = $this->requiredText($row['Name'] ?? null, 255, 'Product.Name');
                $category = $this->optionalText($row['SideGroupErpCode'] ?? null, 191, 'Product.SideGroupErpCode');
                if (isset($identities[$erp]) || ($category !== null && !isset($warehouse['categories'][$category]))) {
                    throw new InvalidArgumentException('Duplicate ERP identity or unknown category.');
                }
                $identities[$erp] = true;
                if (isset($codes[$code])) {
                    $duplicates++;
                }
                $codes[$code] = true;
                $products[$code] ??= ['code' => $code, 'name' => $productName];

                $prices = [];
                for ($i = 1; $i <= 10; $i++) {
                    $prices['sell_' . $i] = $this->decimal($row[$i === 1 ? 'SellPrice' : 'SellPrice' . $i] ?? null, 16, false);
                }
                $prices['buy'] = $this->decimal($row['BuyPrice'] ?? null, 16, false);
                $prices['last_buy'] = $this->decimal($row['LastBuyPrice'] ?? null, 16, false);
                $prices['carton_sell'] = $this->decimal($row['SelPriceKarton'] ?? $row['selpricekarton'] ?? null, 16, false);

                $modified = $row['modifyDate'] ?? null;
                // The live Holoo instance emits local Gregorian timestamps; do not guess other formats.
                $modified = is_string($modified) && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $modified)
                    ? CarbonImmutable::parse($modified, 'Asia/Tehran')->utc() : null;
                $warehouses[$group]['items'][] = [
                    'code' => $code,
                    'category_code' => $category,
                    'external_erp_code' => $erp,
                    'external_article_id' => $this->optionalText($row['ArticleId'] ?? null, 100, 'ArticleId', true),
                    'source_name' => $productName,
                    'unit_erp_code' => $this->normalizeUnitCode($row['UnitErpCode'] ?? null),
                    'unit_name' => $this->optionalText($row['unitTitle'] ?? null, 100, 'unitTitle'),
                    'quantity' => $this->decimal($row['Few'] ?? null, 14),
                    'quantity_cartons' => $this->decimal($row['FewKarton'] ?? $row['fewkarton'] ?? null, 14),
                    'quantity_retail' => $this->decimal($row['FewTak'] ?? null, 14),
                    'quantity_all_invoices' => $this->decimal($row['FewSpd'] ?? null, 14),
                    'count_in_carton' => $this->decimal($row['CountInKarton'] ?? null, 14, false),
                    'count_in_package' => $this->decimal($row['CountInBasteh'] ?? null, 14, false),
                    'is_active' => $this->boolean($row['IsActive'] ?? true),
                    'is_service' => $this->boolean($row['service'] ?? false),
                    'external_updated_at' => $modified,
                    'prices' => $prices,
                ];
                if (++$productCount > 50000) {
                    throw new InvalidArgumentException('Snapshot is limited to 50,000 product rows.');
                }
            }
        }
        if ($productCount === 0) {
            throw new InvalidArgumentException('An entirely empty snapshot is not accepted.');
        }

        return [
            'system' => $system,
            'instance_key' => $instance,
            'name' => $name,
            'observed_at' => $observed,
            'hash' => $hash,
            'warehouses' => array_values($warehouses),
            'products' => array_values($products),
            'item_count' => $productCount,
            'duplicate_code_count' => $duplicates,
        ];
    }

    private function normalizeUnitCode(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $value = trim((string)$value);

        if ($value === '' || $value === '0') {
            return null;
        }

        return $this->optionalText($value, 191, 'UnitErpCode');
    }

    /** @return list<array<string,mixed>> */
    private function rows(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException($field . ' must be a JSON list.');
        }
        foreach ($value as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new InvalidArgumentException('Invalid row in ' . $field . '.');
            }
        }
        return $value;
    }

    private function requiredText(mixed $value, int $length, string $field): string
    {
        $text = $this->optionalText($value, $length, $field);
        if ($text === null) {
            throw new InvalidArgumentException('Missing ' . $field . '.');
        }
        return $text;
    }

    private function optionalText(mixed $value, int $length, string $field, bool $integerAllowed = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !($integerAllowed && is_int($value))) {
            throw new InvalidArgumentException('Invalid ' . $field . '; codes must be strings.');
        }
        $text = trim((string)$value);
        if (mb_strlen($text) > $length || str_contains($text, "\0")) {
            throw new InvalidArgumentException('Invalid ' . $field . '.');
        }
        return $text === '' ? null : $text;
    }

    private function decimal(mixed $value, int $digits, bool $signed = true): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException('Invalid decimal field.');
        }
        // Never silently round source values. Use decimal strings for high-precision inputs.
        $value = trim((string)$value);
        // Normalize monetary precision to four decimal places.
        if ($digits === 16 && is_numeric($value)) {
            $value = number_format((float) $value, 4, '.', '');
        }
        $pattern = '/\A' . ($signed ? '-?' : '') . '\d{1,' . $digits . '}(?:\.\d{1,4})?\z/';
        if (!preg_match($pattern, $value)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid decimal: value=%s | digits=%d | signed=%s | line=%s',
                $value,
                $digits,
                $signed ? 'yes' : 'no',
                debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line'] ?? '?',
            ));
        }
        return $value;
    }

    private function boolean(mixed $value): bool
    {
        return match ($value) {
            true, 1, '1' => true,
            false, 0, '0' => false,
            default => throw new InvalidArgumentException('Invalid boolean field.'),
        };
    }

}
