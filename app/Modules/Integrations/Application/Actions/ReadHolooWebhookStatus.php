<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Application\Actions;

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Throwable;

/**
 * فقط وضعیت سرویس وب‌هوک و لیست جدول‌های ثبت‌شده را از هلو می‌خواند.
 * قرارداد Get در Help هلو مستند است ولی شکل دقیق پاسخ نسخه نصب‌شده هنوز تأیید نشده.
 * پاسخ ناشناخته را «نامشخص» اعلام می‌کند و هرگز start/stop/subscribe POST نمی‌زند.
 */
final class ReadHolooWebhookStatus
{
    public const TABLES = ['customer', 'product', 'mainGroup', 'sideGroup', 'resInvoice', 'orderDetail', 'invoice', 'preInvoiceDetail'];

    public function __construct(private readonly HolooClient $client)
    {
    }

    /** نتیجه مستقل هر دو درخواست را برمی‌گرداند؛ خطای یکی دیگری را پاک نمی‌کند. */
    public function execute(): array
    {
        $result = ['running' => null, 'running_error' => null, 'subscribed' => null, 'subscription_error' => null];
        try {
            $payload = $this->getWithFallback('webhookController/isWebhookRunning', 'Webhook/isWebhookRunning');
            $result['running'] = $this->parseRunning($payload);
            if ($result['running'] === null) {
                $result['running_error'] = 'WEBHOOK_STATUS_UNRECOGNIZED';
            }
        } catch (HolooException $e) {
            $result['running_error'] = $e->reason;
        } catch (Throwable) {
            $result['running_error'] = 'WEBHOOK_STATUS_FAILED';
        }

        try {
            $payload = $this->getWithFallback('Webhook/subscribe', 'webhook/subscribe');
            $result['subscribed'] = $this->parseSubscriptions($payload);
            if ($result['subscribed'] === null) {
                $result['subscription_error'] = 'WEBHOOK_SUBSCRIPTIONS_UNRECOGNIZED';
            }
        } catch (HolooException $e) {
            $result['subscription_error'] = $e->reason;
        } catch (Throwable) {
            $result['subscription_error'] = 'WEBHOOK_SUBSCRIPTIONS_FAILED';
        }
        return $result;
    }

    /** در نسخه‌های مختلف هلو، نام مسیر متفاوت است؛ فقط خطای نبودن مسیر را دوباره امتحان می‌کنیم. */
    private function getWithFallback(string $primary, string $fallback): array
    {
        try {
            return $this->client->get($primary);
        } catch (HolooException $e) {
            if (!in_array($e->httpStatus, [404, 405], true)) {
                throw $e;
            }
            return $this->client->get($fallback);
        }
    }

    /** فقط فیلد صریح running را تفسیر می‌کنیم؛ State عمومی الزاماً وضعیت وب‌هوک نیست. */
    public function parseRunning(array $payload): ?bool
    {
        foreach (['isWebhookRunning', 'IsWebhookRunning', 'running', 'Running'] as $key) {
            if (array_key_exists($key, $payload)) {
                $value = $payload[$key];
                return is_bool($value) ? $value : (is_string($value) && in_array(strtolower(trim($value)), ['true', 'false'], true) ? strtolower(trim($value)) === 'true' : null);
            }
        }
        return null;
    }

    /** URL مقصد، کلید API و سایر اطلاعات خصوصی پاسخ عمداً حذف می‌شوند. */
    public function parseSubscriptions(array $payload): ?array
    {
        $rows = array_is_list($payload) ? $payload : ($payload['subscriptions'] ?? $payload['Subscriptions'] ?? null);
        if (!is_array($rows) || !array_is_list($rows)) {
            return null;
        }
        $tables = [];
        foreach ($rows as $row) {
            $name = is_string($row) ? $row : (is_array($row) ? ($row['tablename'] ?? $row['tableName'] ?? $row['TableName'] ?? null) : null);
            if (!is_string($name) || trim($name) === '') {
                return null;
            }
            foreach (self::TABLES as $known) {
                if (strcasecmp($name, $known) === 0) {
                    $tables[] = $known;
                    break;
                }
            }
        }
        return array_values(array_unique($tables));
    }
}
