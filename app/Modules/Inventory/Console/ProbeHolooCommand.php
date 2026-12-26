<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Illuminate\Console\Command;
use Throwable;

final class ProbeHolooCommand extends Command
{
    protected $signature = 'inventory:probe-holoo';

    protected $description = 'Verify Holoo HTTPS authentication and read its main groups without changing CRM data';

    public function handle(HolooClient $client): int
    {
        try {
            $result = $client->get('MainGroup');
            $groups = $result['mainGroup'] ?? null;
            if (!is_array($groups) || !array_is_list($groups) || $groups === []) {
                throw new HolooException('MAIN_GROUP_INVALID_RESPONSE');
            }
            $rows = [];
            foreach ($groups as $group) {
                if (!is_array($group) || !is_string($group['Name'] ?? null) || !is_string($group['ErpCode'] ?? null)) {
                    throw new HolooException('MAIN_GROUP_INVALID_ROW');
                }
                $rows[] = [$group['Name'], $group['ErpCode']];
            }
            $this->table(['Warehouse / MainGroup', 'ERP code'], $rows);
            $this->info('HTTPS and authenticated MainGroup read succeeded. No inventory records written.');

            return self::SUCCESS;
        } catch (HolooException $exception) {
            $this->error($exception->getMessage());
        } catch (Throwable) {
            $this->error('Probe failed. Check the CRM cache and Holoo configuration.');
        }

        return self::FAILURE;
    }
}
