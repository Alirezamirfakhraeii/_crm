<?php

use App\Models\User;
use App\Modules\Catalog\Application\Queries\ProductCatalogReader;
use App\Modules\Inventory\Application\Actions\ImportInventorySnapshotAction;
use App\Modules\Inventory\Infrastructure\Holoo\HolooSnapshotReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function asa015ImportFixture(): void
{
    // Isolated synthetic test data, never installed into the real local/production DB.
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/inventory/demo-snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
    config(['inventory.allow_demo' => true]);
    app(ImportInventorySnapshotAction::class)->execute(
        app(HolooSnapshotReader::class)->normalize($fixture, hash('sha256', json_encode($fixture, JSON_THROW_ON_ERROR))),
    );
}

test('product catalog uses one commercial code and conservative stock totals', function () {
    asa015ImportFixture();
    $reader = app(ProductCatalogReader::class);
    $result = $reader->listing(null);
    expect($result['stats']['total'])->toBe(5);
    $rows = collect($result['products']['data'])->keyBy('code');
    expect((float) $rows['DEMO-1001']['total'])->toBe(16.0);
    expect((float) $rows['DEMO-1001']['reference_price'])->toBe(51700000.0);
    expect((float) $rows['DEMO-1002']['total'])->toBe(0.0);
    expect($rows['DEMO-1003']['total'])->toBeNull();
    expect($rows['DEMO-1004']['total'])->toBeNull();
    expect($rows['DEMO-1005']['total'])->toBeNull();
    expect($reader->listing(null, '', 'available')['products']['total'])->toBe(1);
    expect($reader->listing(null, '', 'unknown')['products']['total'])->toBe(3);
    expect($reader->listing(null, 'DEMO-1002')['products']['total'])->toBe(1);

    $detail = $reader->detail(null, $rows['DEMO-1004']['id']);
    $duplicate = collect($detail['locations'])->firstWhere('status', 'duplicate');
    expect($duplicate['items'])->toHaveCount(2);
    expect($duplicate['items'][0]['prices'])->not->toHaveKey('buy');
    expect($duplicate['items'][0]['prices'])->not->toHaveKey('last_buy');
});

test('image filter recognizes only published non-deleted records without contacting storage', function () {
    asa015ImportFixture();
    config(['filesystems.disks.product_ftp.url' => 'https://cdn.asagallery.shop/images']);
    foreach (['DEMO-1001' => 'published', 'DEMO-1002' => 'pending', 'DEMO-1003' => 'published'] as $code => $status) {
        DB::table('product_images')->insert([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'file_name' => $code.'.webp',
            'disk' => 'product_ftp',
            'storage_path' => $code.'.webp',
            'optimized_size' => 100,
            'width' => 10,
            'height' => 10,
            'checksum' => str_repeat('a', 64),
            'status' => $status,
            'deleted_at' => $code === 'DEMO-1003' ? now() : null,
        ]);
    }
    $reader = app(ProductCatalogReader::class);
    $result = $reader->listing(null, '', '', 'registered');
    expect($result['stats']['with_image'])->toBe(1);
    expect($result['products']['total'])->toBe(1);
    expect($result['products']['data'][0]['image_url'])->toBe('https://cdn.asagallery.shop/images/DEMO-1001.webp');
    expect($reader->listing(null, '', '', 'missing')['products']['total'])->toBe(4);
});

test('product catalog hides demo data unless explicitly enabled and rejects inaccessible detail', function () {
    asa015ImportFixture();
    config(['inventory.allow_demo' => false]);
    $reader = app(ProductCatalogReader::class);
    expect($reader->listing(null)['products']['total'])->toBe(0);
    $this->withoutVite();
    $this->actingAs(User::factory()->create());
    $this->get(route('products.show', ['product' => DB::table('products')->value('id')]))->assertNotFound();
});

test('all active users may open the catalog, inactive users may not', function () {
    $this->withoutVite();
    $this->get(route('products.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['username' => 'catalog-reader']))->get(route('products.index'))->assertOk();
    $this->actingAs(User::factory()->inactive()->create(['username' => 'inactive-catalog-reader']))->get(route('products.index'))->assertForbidden();
});

test('live catalog resolves CDN candidates by normalized commercial code without remote I/O', function () {
    $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/inventory/demo-snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
    $fixture['system'] = 'holoo';
    $fixture['instance_key'] = 'test-cdn';
    foreach ($fixture['productsByWarehouse'] as &$rows) {
        foreach ($rows as &$row) {
            if ($row['Code'] === 'DEMO-1001') {
                $row['Code'] = '11101-b';
            }
        }
        unset($row);
    }
    unset($rows);

    config([
        'inventory.price_reference_warehouse_code' => 'demo-adl',
        'filesystems.disks.product_ftp.url' => 'https://cdn.asagallery.shop/images/',
        'filesystems.disks.image_library.url' => 'http://localhost/storage/product-images',
    ]);

    app(ImportInventorySnapshotAction::class)->execute(
        app(HolooSnapshotReader::class)->normalize($fixture, hash('sha256', json_encode($fixture, JSON_THROW_ON_ERROR))),
    );

    // A published registry entry wins; pending and deleted entries must not reappear.
    foreach (['DEMO-1002' => 'published', 'DEMO-1003' => 'deleted', 'DEMO-1004' => 'pending'] as $code => $status) {
        DB::table('product_images')->insert([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'file_name' => $code.'.webp',
            'disk' => 'image_library',
            'storage_path' => 'legacy/'.$code.'.webp',
            'optimized_size' => 100,
            'width' => 10,
            'height' => 10,
            'checksum' => str_repeat('a', 64),
            'status' => $status,
            'deleted_at' => $status === 'deleted' ? now() : null,
        ]);
    }

    \Illuminate\Support\Facades\Http::fake();
    $reader = app(ProductCatalogReader::class);
    $result = $reader->listing(null);
    $products = collect($result['products']['data'])->keyBy('code');

    expect($products['11101-b']['image_url'])->toBe('https://cdn.asagallery.shop/images/11101-B.webp');
    expect($products['11101-b']['image_registered'])->toBeFalse();
    expect($reader->detail(null, $products['11101-b']['id'])['product']['image_url'])->toBe($products['11101-b']['image_url']);
    expect($products['DEMO-1002']['image_url'])->toBe('http://localhost/storage/product-images/legacy/DEMO-1002.webp');
    expect($products['DEMO-1002']['image_fallback_url'])->toBe('https://cdn.asagallery.shop/images/DEMO-1002.webp');
    expect($products['DEMO-1003']['image_url'])->toBeNull();
    expect($products['DEMO-1004']['image_url'])->toBeNull();
    expect($result['stats']['with_image'])->toBe(1);
    expect($reader->listing(null, '', '', 'registered')['products']['total'])->toBe(1);
    expect($reader->listing(null, '', '', 'missing')['products']['total'])->toBe(3);

    config(['filesystems.disks.product_ftp.url' => 'http://cdn.asagallery.shop/images']);
    expect($reader->listing(null, '11101-b')['products']['data'][0]['image_url'])->toBeNull();

    \Illuminate\Support\Facades\Http::assertNothingSent();
});
