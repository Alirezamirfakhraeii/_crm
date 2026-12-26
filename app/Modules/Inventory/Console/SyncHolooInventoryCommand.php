<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use App\Modules\Inventory\Application\Actions\ImportInventorySnapshotAction;
use App\Modules\Inventory\Infrastructure\Holoo\FetchHolooInventorySnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class SyncHolooInventoryCommand extends Command
{
    protected $signature = 'inventory:sync-holoo
        {--apply : Commit the validated live snapshot to CRM}
        {--allow-reduction : Accept an explicitly reviewed major reduction in source rows}';

    protected $description = 'Read real warehouse stock and prices from Holoo over HTTPS';

    public function handle(HolooClient $client, FetchHolooInventorySnapshot $fetch, ImportInventorySnapshotAction $import): int
    {
        $lock = null;
        $locked = false;
        $started = now();
        try {
            $client->validateConfiguration();
            $lock = Cache::lock('holoo:inventory-sync:'.hash('sha256', (string) config('holoo.instance_key')), 3600);
            $locked = $lock->get();
            if (!$locked) {
                $this->warn('An inventory sync is already in progress.');
                return self::FAILURE;
            }
            $scope = (string) config('inventory.price_reference_warehouse_code');
            $this->info('Reading selected MainGroup only: '.$scope.' (no writes to Holoo).');
            $snapshot = $fetch->execute(function (string $name, int $count): void {
                $this->line($name.': '.$count.' rows');
            });
            $this->table(['Source', 'Warehouses', 'Commercial codes', 'Items', 'Duplicate-code rows'], [[
                'holoo:'.$snapshot['instance_key'], count($snapshot['warehouses']),
                count($snapshot['products']), $snapshot['item_count'], $snapshot['duplicate_code_count'],
            ]]);

            $this->assertNotUnexpectedReduction($snapshot, $scope);
            if (!$this->option('apply')) {
                $this->info('DRY RUN — live data validated. No inventory rows changed.');
                return self::SUCCESS;
            }

            $changed = $import->execute($snapshot, $scope);
            $this->info($changed ? 'Live Holoo inventory imported into CRM.' : 'Snapshot already imported.');
            return self::SUCCESS;
        } catch (HolooException $exception) {
            $this->error($exception->getMessage());
            $this->recordFailure($started, $exception->reason, $locked);
        } catch (InvalidArgumentException $exception) {
            // Normalizer messages are deliberately field-level and never contain credential values.
            $this->error($exception->getMessage());
            $this->recordFailure($started, 'SNAPSHOT_VALIDATION_FAILED', $locked);
        } catch (Throwable) {
            $this->error('Holoo inventory sync failed. Previous committed inventory is unchanged.');
            $this->recordFailure($started, 'INVENTORY_SYNC_FAILED', $locked);
        } finally {
            if ($locked && $lock !== null) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    $this->warn('Sync lock could not be released; it will expire automatically.');
                }
            }
        }
        return self::FAILURE;
    }

    /** @param array<string,mixed> $snapshot */
    private function assertNotUnexpectedReduction(array $snapshot, string $scope): void
    {
        if ($this->option('allow-reduction')) {
            return;
        }
        $current = DB::table('warehouses as w')
            ->join('integration_connections as c', 'c.id', '=', 'w.integration_connection_id')
            ->leftJoin('product_items as i', function ($join): void {
                $join->on('i.warehouse_id', '=', 'w.id')->where('i.is_present', true);
            })
            ->where('c.system', 'holoo')->where('c.instance_key', $snapshot['instance_key'])
            ->where('w.external_erp_code', $scope)->where('w.is_present', true)->groupBy('w.external_erp_code')
            ->selectRaw('w.external_erp_code, COUNT(i.id) AS items')->pluck('items', 'external_erp_code');
        $incoming = collect($snapshot['warehouses'])->keyBy('external_erp_code');
        foreach ($current as $code => $oldCount) {
            $group = $incoming->get($code);
            $newCount = $group === null ? 0 : count($group['items']);
            $oldCount = (int) $oldCount;
            if ($group === null || ($oldCount > 0 && $newCount === 0) || ($oldCount >= 20 && $newCount < $oldCount / 2)) {
                throw new HolooException('UNEXPECTED_WAREHOUSE_REDUCTION');
            }
        }
    }

    private function recordFailure(\DateTimeInterface $started, string $code, bool $locked): void
    {
        // A dry run is always read-only. First-time failures are reported in CLI without creating a source.
        if (!$locked || !$this->option('apply')) {
            return;
        }
        try {
            $id = DB::table('integration_connections')->where('system', 'holoo')
                ->where('instance_key', (string) config('holoo.instance_key'))->value('id');
            if ($id === null) {
                return;
            }
            DB::table('integration_sync_runs')->insert([
                'integration_connection_id' => $id,
                'resource' => 'inventory', 'status' => 'failed', 'error_code' => substr($code, 0, 100),
                'started_at' => $started, 'finished_at' => now(), 'rows_processed' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable) {
            // Never expose upstream credentials or raw database errors through CLI.
        }
    }
}
