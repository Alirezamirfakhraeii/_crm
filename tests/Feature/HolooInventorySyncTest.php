<?php

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use App\Modules\Catalog\Application\Queries\ProductCatalogReader;
use App\Modules\Inventory\Application\Actions\ImportInventorySnapshotAction;
use App\Modules\Inventory\Application\Actions\ListInventoryAction;
use App\Modules\Inventory\Infrastructure\Holoo\HolooSnapshotReader;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'holoo.enabled' => true,
        'holoo.url' => 'https://holoo.example.test/TncHoloo/api',
        'holoo.username' => 'read-only-test',
        'holoo.password_base64' => base64_encode('test-only'),
        'holoo.database' => 'Holoo1',
        'holoo.instance_key' => 'test-holoo',
        'inventory.stock_warehouse_codes' => ['demo-adl', 'demo-almas', 'demo-noor'],
        'inventory.price_reference_warehouse_code' => 'demo-adl',
    ]);
    Http::preventStrayRequests();
});

function asa014FakeHoloo(bool $broken = false): void
{
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/inventory/demo-snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
    Http::fake(function (Request $request) use ($fixture, $broken) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if (str_ends_with($path, '/Login')) {
            expect($request->method())->toBe('POST');
            return Http::response(['Login' => ['State' => 'True', 'Token' => 'Bearer test-token']], 200);
        }
        expect($request->hasHeader('Authorization', 'Bearer test-token'))->toBeTrue();
        expect($request->method())->toBe('GET');
        if (str_ends_with($path, '/MainGroup')) {
            return Http::response(['mainGroup' => $fixture['mainGroup']], 200);
        }
        if (str_ends_with($path, '/SideGroup')) {
            return Http::response(['sideGroup' => $fixture['sideGroup']], 200);
        }
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $group = $query['maingrouperpcode'] ?? '';
        expect($query['getimage'])->toBe('false');
        expect($group)->toBe('demo-adl');
        if ($broken && $group === 'demo-adl') {
            return Http::response(['error' => 'unavailable'], 503);
        }
        return Http::response(['product' => $fixture['productsByWarehouse'][$group]], 200);
    });
}

test('live HTTPS sync dry run reads real endpoint contract without inventory writes', function () {
    asa014FakeHoloo();
    $this->artisan('inventory:sync-holoo')->assertSuccessful();
    expect(DB::table('products')->count())->toBe(0);
    expect(DB::table('product_items')->count())->toBe(0);
    Http::assertSentCount(4);
});

test('live sync imports actual source records and does not require username allowlist', function () {
    asa014FakeHoloo();
    $this->artisan('inventory:sync-holoo', ['--apply' => true])->assertSuccessful();
    expect(DB::table('integration_connections')->where('system', 'holoo')->count())->toBe(1);
    expect(DB::table('products')->count())->toBe(4);
    expect(DB::table('product_items')->count())->toBe(5);
    expect(DB::table('warehouses')->count())->toBe(1);
    $result = app(ListInventoryAction::class)->execute(null, null, '');
    expect($result['products']['total'])->toBe(4);
    expect($result['warehouses'])->toHaveCount(1);
    $row = collect($result['products']['data'])->firstWhere('code', 'DEMO-1001');
    expect((float) $row['total'])->toBe(12.0);
    expect($result['stale'])->toBeFalse();
});

test('failed product group does not publish any partial data', function () {
    asa014FakeHoloo(true);
    $this->artisan('inventory:sync-holoo', ['--apply' => true])->assertFailed();
    expect(DB::table('products')->count())->toBe(0);
    expect(DB::table('product_items')->count())->toBe(0);
});

test('plain HTTP is rejected before sending credentials', function () {
    config(['holoo.url' => 'http://holoo.example.test/TncHoloo/api']);
    Http::fake();
    expect(fn () => app(HolooClient::class)->get('MainGroup'))->toThrow(HolooException::class, 'HOLOO_HTTPS_URL_REQUIRED');
    Http::assertNothingSent();
});

test('Adl scope uses only its stock and price even before a new sync; scoped sync preserves other warehouses', function () {
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/inventory/demo-snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
    $fixture['system'] = 'holoo';
    $fixture['instance_key'] = 'test-holoo';
    $fixture['productsByWarehouse']['demo-adl'][0]['SellPrice'] = '12345000';
    $fixture['productsByWarehouse']['demo-adl'][0]['UnitErpCode'] = null;
    // Old full snapshot still has Almas as reference. The operational policy must use Adl now.
    app(ImportInventorySnapshotAction::class)->execute(
        app(HolooSnapshotReader::class)->normalize($fixture, hash('sha256', json_encode($fixture, JSON_THROW_ON_ERROR))),
    );

    $reader = app(ProductCatalogReader::class);
    $list = $reader->listing(null);
    expect($list['stats']['total'])->toBe(4);
    expect($list['price_reference'])->toBe('نمونه عدل');
    $row = collect($list['products']['data'])->firstWhere('code', 'DEMO-1001');
    expect((float) $row['reference_price'])->toBe(12345000.0);
    expect((float) $row['total'])->toBe(12.0);
    expect($reader->listing(null, 'DEMO-1005')['products']['total'])->toBe(0);
    expect($reader->detail(null, $row['id'])['locations'])->toHaveCount(1);
    expect($reader->listing(null, 'DEMO-1004')['products']['data'][0]['total'])->toBeNull();
    $inventory = app(ListInventoryAction::class)->execute(null, null, 'DEMO-1001');
    expect((float) $inventory['products']['data'][0]['total'])->toBe(12.0);
    expect((float) $inventory['products']['data'][0]['reference_price'])->toBe(12345000.0);

    $otherId = DB::table('warehouses')->where('external_erp_code', 'demo-almas')->value('id');
    $before = DB::table('product_items')->where('warehouse_id', $otherId)->orderBy('id')->get()->toJson();
    $otherTimestamp = DB::table('warehouses')->where('id', $otherId)->value('last_synced_at');

    asa014FakeHoloo();
    $this->artisan('inventory:sync-holoo', ['--apply' => true])->assertSuccessful();

    expect(DB::table('product_items')->where('warehouse_id', $otherId)->orderBy('id')->get()->toJson())->toBe($before);
    $other = DB::table('warehouses')->where('id', $otherId)->first();
    expect((bool) $other->is_present)->toBeTrue();
    expect((bool) $other->is_price_reference)->toBeFalse();
    expect($other->last_synced_at)->toBe($otherTimestamp);
    expect(DB::table('product_items')->count())->toBe(14);
    Http::assertSentCount(4);
});
