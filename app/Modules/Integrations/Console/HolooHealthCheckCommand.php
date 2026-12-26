<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Console;

use App\Modules\Integrations\Application\Actions\ProbeHolooConnection;
use Illuminate\Console\Command;
use Throwable;

/** نقطه ورود خط فرمان و زمان‌بندی برای همان سرویس بررسی سلامت که پنل استفاده می‌کند. */
final class HolooHealthCheckCommand extends Command
{
    protected $signature = 'holoo:health-check';
    protected $description = 'Read Holoo health and webhook status; save CRM diagnostics only';

    /** کد خروجی 0 فقط وقتی MainGroup واقعی و انبار مرجع تأیید شده‌اند. */
    public function handle(ProbeHolooConnection $probe): int
    {
        try {
            $result = $probe->execute();
            $this->line($result);
            return $result === 'OK' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('HEALTH_CHECK_FAILED');
            return self::FAILURE;
        }
    }
}
