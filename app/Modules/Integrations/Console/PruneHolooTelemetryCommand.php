<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * جلوگیری از رشد دائمی گزارش HTTP و Health.
 * پاکسازی دسته‌ای کوچک است تا قفل/بار دیتابیس کم باشد؛ هرگز تاریخچه import موجودی حذف نمی‌شود.
 */
final class PruneHolooTelemetryCommand extends Command
{
    protected $signature = 'holoo:prune-telemetry';
    protected $description = 'Prune expired Holoo telemetry without deleting inventory history';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(7, (int) config('holoo-monitor.retention_days', 30)));
        $deleted = 0;
        foreach ([
            DB::table('integration_api_requests')->where('system', 'holoo')->where('finished_at', '<', $cutoff),
            DB::table('integration_sync_runs')->where('resource', 'health')->where('finished_at', '<', $cutoff)
                ->whereIn('integration_connection_id', DB::table('integration_connections')->where('system', 'holoo')->select('id')),
        ] as $query) {
            // آخرین بررسی سلامت و آخرین موفقیت هر اتصال حتی پس از انقضا حفظ می‌شوند.
            if ($query->from === 'integration_sync_runs') {
                $query->whereNotIn('id', DB::table('integration_sync_runs')->where('resource', 'health')
                    ->groupBy('integration_connection_id', 'status')->selectRaw('MAX(id)'));
            }
            for ($batch = 0; $batch < 20; $batch++) {
                $ids = (clone $query)->orderBy('id')->limit(500)->pluck('id');
                if ($ids->isEmpty()) {
                    break;
                }
                $deleted += DB::table($query->from)->whereIn('id', $ids)->delete();
            }
        }
        $this->info('Pruned rows: '.$deleted);
        return self::SUCCESS;
    }
}
