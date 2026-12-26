<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Holoo;

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;

final class FetchHolooInventorySnapshot
{
    public function __construct(private readonly HolooClient $client, private readonly HolooSnapshotReader $reader) {}

    /** @param callable(string,int):void|null $progress @return array<string,mixed> */
    public function execute(?callable $progress = null): array
    {
        $this->client->validateConfiguration();
        $captured = now()->utc()->toIso8601String();
        $main = $this->list($this->client->get('MainGroup'), 'mainGroup');
        if ($main === [] || count($main) > 30) {
            throw new HolooException('INVALID_MAIN_GROUP_COUNT');
        }
        $scope = (string) config('inventory.price_reference_warehouse_code');
        $seen = [];
        $selected = null;
        foreach ($main as $group) {
            $code = $group['ErpCode'] ?? null;
            $name = $group['Name'] ?? null;
            if (!is_string($code) || trim($code) === '' || !is_string($name) || isset($seen[$code])) {
                throw new HolooException('INVALID_MAIN_GROUP_IDENTITY');
            }
            $seen[$code] = true;
            if ($code === $scope) {
                $selected = $group;
            }
        }
        if ($selected === null) {
            throw new HolooException('REFERENCE_MAIN_GROUP_NOT_FOUND');
        }

        // Preserve ERP category metadata for existing relationships, but SideGroup
        // never decides which products appear. No other MainGroup is downloaded.
        $side = array_values(array_filter(
            $this->list($this->client->get('SideGroup'), 'sideGroup'),
            fn (array $row): bool => ($row['MainErpCode'] ?? $row['MainGroupErpcode'] ?? null) === $scope,
        ));
        $main = [$selected];
        $products = [];
        $rowCount = 0;
        foreach ($main as $group) {
            $code = $group['ErpCode'];
            $name = $group['Name'];
            // This unpaginated, group-scoped endpoint is the same contract used by
            // the existing ASA price sync. Never turn a failed request into an empty list.
            $result = $this->client->get('Product', [
                'maingrouperpcode' => $code,
                'getimage' => 'false',
                'getImagePath' => 'false',
            ]);
            $rows = $this->list($result, 'product', true);
            foreach ($rows as &$row) {
                // Drop unused images and auxiliary fields to bound memory; retain normalizer fields.
                $row = array_intersect_key($row, array_flip([
                    'Code', 'Name', 'ErpCode', 'ArticleId', 'MainGroupErpCode', 'SideGroupErpCode',
                    'UnitErpCode', 'unitTitle', 'Few', 'FewKarton', 'fewkarton', 'FewTak', 'FewSpd',
                    'CountInKarton', 'CountInBasteh', 'IsActive', 'service', 'modifyDate',
                    'SellPrice', 'SellPrice2', 'SellPrice3', 'SellPrice4', 'SellPrice5', 'SellPrice6',
                    'SellPrice7', 'SellPrice8', 'SellPrice9', 'SellPrice10', 'BuyPrice', 'LastBuyPrice',
                    'SelPriceKarton', 'selpricekarton',
                ]));
            }
            unset($row);
            $products[$code] = $rows;
            $rowCount += count($rows);
            if ($rowCount > 50000) {
                throw new HolooException('PRODUCT_ROW_LIMIT_EXCEEDED');
            }
            if ($progress !== null) {
                $progress($name, count($rows));
            }
        }

        $data = [
            'system' => 'holoo',
            'instance_key' => (string) config('holoo.instance_key'),
            'connection_name' => (string) config('holoo.name'),
            'captured_at' => $captured,
            'full_snapshot' => true,
            'stock_warehouse_codes' => [$scope],
            'price_reference_warehouse_code' => $scope,
            'mainGroup' => $main,
            'sideGroup' => $side,
            'productsByWarehouse' => $products,
        ];
        return $this->reader->normalize($data, hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)));
    }

    /** @return list<array<string,mixed>> */
    private function list(array $payload, string $key, bool $allowBareEmpty = false): array
    {
        if ($allowBareEmpty && $payload === []) {
            return [];
        }
        $rows = $payload[$key] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new HolooException($key.'_INVALID_LIST');
        }
        // Do not accept an API response explicitly reporting a partial page.
        if (isset($payload['total']) && is_numeric($payload['total']) && (int) $payload['total'] > count($rows)) {
            throw new HolooException($key.'_PARTIAL_LIST');
        }
        foreach ($rows as $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new HolooException($key.'_INVALID_ROW');
            }
        }
        return $rows;
    }
}
