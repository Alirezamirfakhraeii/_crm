<?php

declare(strict_types=1);

namespace App\Modules\Customers\Console;

use App\Modules\Customers\Application\Actions\SyncHolooCustomers;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Illuminate\Console\Command;
use Throwable;

/** ورودی CLI و Scheduler؛ dry-run پیش‌فرض است و تنها --apply در CRM می‌نویسد. */
final class SyncHolooCustomersCommand extends Command
{
    protected $signature = 'customers:sync-holoo {--apply : Save validated purchasers in CRM}';
    protected $description = 'Read Holoo purchasers and optionally sync into CRM';

    public function handle(SyncHolooCustomers $action): int
    {
        try {
            $result = $action->execute((bool) $this->option('apply'));
            $this->table(['Received', 'Purchasers', 'Skipped sellers', 'New CRM customers'], [array_values($result)]);
            $this->info($this->option('apply') ? 'Customers imported into CRM. No Holoo writes.' : 'DRY RUN — No customer data written.');
            return self::SUCCESS;
        } catch (HolooException $e) {
            $this->error($e->reason);
        } catch (Throwable) {
            $this->error('CUSTOMER_SYNC_FAILED');
        }
        return self::FAILURE;
    }
}
