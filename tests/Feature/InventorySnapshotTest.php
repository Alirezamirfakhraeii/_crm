<?php

use App\Models\User;
use App\Modules\Inventory\Application\Actions\ImportInventorySnapshotAction;
use App\Modules\Inventory\Application\Actions\ListInventoryAction;
use App\Modules\Inventory\Infrastructure\Holoo\HolooSnapshotReader;
use Illuminate\Support\Facades\DB;

function asa014Fixture(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/inventory/demo-snapshot.json')), true, 512, JSON_THROW_ON_ERROR);
}

function asa014Normalize(array $data): array
{
    return app(HolooSnapshotReader::class)->normalize($data, hash('sha256', json_encode($data, JSON_THROW_ON_ERROR)));
}

test('snapshot command defaults to dry run and changes no catalog records', function () {
    $this->artisan('inventory:import-snapshot', ['file' => base_path('tests/Fixtures/inventory/demo-snapshot.json')])
        ->assertSuccessful();
    expect(DB::table('products')->count())->toBe(0);
    expect(DB::table('integration_connections')->count())->toBe(0);
});

test('same commercial code is shared across warehouses but duplicate ERP rows remain separate', function () {
    $snapshot = asa014Normalize(asa014Fixture());
    $import = app(ImportInventorySnapshotAction::class);
    expect($import->execute($snapshot))->toBeTrue();
    expect($import->execute($snapshot))->toBeFalse();
    expect(DB::table('products')->count())->toBe(5);
    expect(DB::table('product_items')->count())->toBe(14);
    expect(DB::table('integration_sync_runs')->count())->toBe(1);

    config(['inventory.allow_demo' => true]);
    $result = app(ListInventoryAction::class)->execute(null, null, '');
    $rows = collect($result['products']['data'])->keyBy('code');
    expect((float) $rows['DEMO-1001']['total'])->toBe(16.0);
    expect((float) $rows['DEMO-1001']['reference_price'])->toBe(51700000.0);
    expect((float) $rows['DEMO-1002']['total'])->toBe(0.0);
    expect($rows['DEMO-1003']['total'])->toBeNull();
    expect($rows['DEMO-1004']['total'])->toBeNull();
    expect($rows['DEMO-1005']['total'])->toBeNull();

    $adl = DB::table('warehouses')->where('external_erp_code', 'demo-adl')->value('id');
    expect($rows['DEMO-1004']['stocks']->{(string) $adl}['status'])->toBe('duplicate');
});

test('older snapshots are rejected and missing items are retained without setting stock to zero', function () {
    $data = asa014Fixture();
    $import = app(ImportInventorySnapshotAction::class);
    $import->execute(asa014Normalize($data));

    $later = $data;
    $later['captured_at'] = '2025-12-02T10:00:00+03:30';
    array_shift($later['productsByWarehouse']['demo-adl']);
    $import->execute(asa014Normalize($later));

    $row = DB::table('product_items')->where('external_erp_code', 'demo-adl-100')->first();
    expect((bool) $row->is_present)->toBeFalse();
    expect((float) $row->quantity)->toBe(12.0);
    expect(fn () => $import->execute(asa014Normalize($data)))->toThrow(InvalidArgumentException::class);
    expect(DB::table('integration_sync_runs')->count())->toBe(2);
});

test('partial snapshots and duplicate exact ERP identities are rejected before writes', function () {
    $data = asa014Fixture();
    $partial = $data;
    unset($partial['productsByWarehouse']['demo-adl']);
    expect(fn () => asa014Normalize($partial))->toThrow(InvalidArgumentException::class);
    $data['productsByWarehouse']['demo-adl'][] = $data['productsByWarehouse']['demo-adl'][0];
    expect(fn () => asa014Normalize($data))->toThrow(InvalidArgumentException::class);
    expect(DB::table('products')->count())->toBe(0);
});

test('inventory route permits every active authenticated user', function () {
    $this->withoutVite();
    $this->get(route('inventory.index'))->assertRedirect(route('login'));
    $user = User::factory()->create(['username' => 'other-user']);
    $this->actingAs($user)->get(route('inventory.index'))->assertOk();
    $inactive = User::factory()->inactive()->create(['username' => 'inventory-admin']);
    $this->actingAs($inactive)->get(route('inventory.index'))->assertForbidden();
    $inactive->forceFill(['is_active' => true])->save();
    $this->withoutVite()->actingAs($inactive)->get(route('inventory.index'))->assertOk();
});
