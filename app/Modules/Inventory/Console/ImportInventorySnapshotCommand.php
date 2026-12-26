<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Modules\Inventory\Application\Actions\ImportInventorySnapshotAction;
use App\Modules\Inventory\Infrastructure\Holoo\HolooSnapshotReader;
use Illuminate\Console\Command;
use Throwable;

final class ImportInventorySnapshotCommand extends Command
{
    protected $signature = 'inventory:import-snapshot {file : Complete Holoo JSON snapshot} {--apply : Write to the local CRM database}';

    protected $description = 'Validate or import a complete offline inventory snapshot (no requests to Holoo)';

    public function handle(HolooSnapshotReader $reader, ImportInventorySnapshotAction $action): int
    {
        try {
            $snapshot = $reader->read((string) $this->argument('file'));
            if ($snapshot['system'] === 'demo' && !app()->environment(['local', 'testing'])) {
                $this->error('Demo snapshots are allowed only in local/testing environments.');
                return self::FAILURE;
            }
            $this->table(['Source', 'Warehouses', 'Codes', 'Items', 'Additional duplicate-code rows'], [[
                $snapshot['system'].':'.$snapshot['instance_key'],
                count($snapshot['warehouses']), count($snapshot['products']),
                $snapshot['item_count'], $snapshot['duplicate_code_count'],
            ]]);
            if (!$this->option('apply')) {
                $this->info('DRY RUN — validated, no database writes.');
                return self::SUCCESS;
            }
            if (app()->isProduction() && !$this->confirm('Apply this complete snapshot to the production CRM database?')) {
                return self::FAILURE;
            }
            $changed = $action->execute($snapshot);
            $this->info($changed ? 'Snapshot imported into CRM.' : 'This snapshot was already imported.');
            return self::SUCCESS;
        } catch (\InvalidArgumentException|\JsonException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        } catch (Throwable) {
            // Do not print raw database queries, source payloads or credentials.
            $this->error('Import failed. No snapshot changes were committed. Inspect the database configuration and migration status.');
            return self::FAILURE;
        }
    }
}
