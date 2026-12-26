<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Holoo;

use App\Modules\Integrations\Infrastructure\Holoo\HolooException;

/**
 * قرارداد ورودی Customer از Help هلو: فقط طرف‌حساب‌های خریدار را می‌پذیرد.
 * شناسه ErpCode مبنای یکتایی است؛ کد، شماره و نام دلیل ادغام مشتری نیستند.
 * مقادیر اختیاری نامعتبر به NULL تبدیل می‌شوند، نه صفر ساختگی.
 */
final class HolooCustomerNormalizer
{
    /** قبل از هر نوشتن محلی، کل پاسخ و هویت یکتا بررسی می‌شود. */
    public function normalize(array $payload): array
    {
        $rows = $payload['Customer'] ?? $payload['customer'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new HolooException('CUSTOMER_INVALID_RESPONSE');
        }
        $result = [];
        $skipped = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new HolooException('CUSTOMER_INVALID_ROW');
            }
            $buyer = $this->flag($row['IsPurchaser'] ?? null);
            if ($buyer === null) {
                throw new HolooException('CUSTOMER_PURCHASER_FLAG_INVALID');
            }
            if (!$buyer) {
                $skipped++;
                continue;
            }
            $id = $row['ErpCode'] ?? null;
            $name = $this->text($row['Name'] ?? null, 250);
            $code = $this->text($row['Code'] ?? null, 100);
            if (!is_string($id) || trim($id) === '' || strlen($id) > 191 || $id !== trim($id)
                || preg_match('/[\x00-\x1f\x7f]/', $id) || $name === null || $code === null) {
                throw new HolooException('CUSTOMER_IDENTITY_INVALID');
            }
            // پیشوند جلوی تبدیل شناسه رشته‌ای عددی به کلید عددی PHP را می‌گیرد.
            $key = 'erp:'.$id;
            if (isset($result[$key])) {
                throw new HolooException('CUSTOMER_DUPLICATE_ERP_ID');
            }
            $entity = match ($this->text($row['Type'] ?? null, 20)) {
                '1' => 'individual',
                '2', '3' => 'legal',
                default => 'unknown',
            };
            $result[$key] = [
                'external_id' => $id, 'external_code' => $code,
                'profile' => [
                    'name' => $name, 'entity_type' => $entity,
                    'mobile' => $this->text($row['Mobile'] ?? null, 255),
                    'phone' => $this->text($row['Tel'] ?? null, 255),
                    'fax' => $this->text($row['Fax'] ?? null, 255),
                    'email' => $this->text($row['Email'] ?? null, 255),
                    'province' => $this->text($row['Ostan'] ?? null, 100),
                    'city' => $this->text($row['City'] ?? null, 100) ?? $this->text($row['CityName'] ?? null, 100),
                    'district' => $this->text($row['Mantagheh'] ?? null, 100),
                    'address' => $this->text($row['Address'] ?? null, 4000),
                    'postal_code' => $this->text($row['ZipCode'] ?? null, 20),
                    'job' => $this->text($row['Job'] ?? null, 200),
                    'is_purchaser' => true,
                    'is_seller' => $this->flag($row['IsSeller'] ?? null),
                    'is_blacklisted' => $this->flag($row['IsBlackList'] ?? null),
                    'balance' => $this->decimal($row['Mandeh'] ?? null),
                    'credit' => $this->decimal($row['Credit'] ?? null),
                    'floating_cheques' => $this->decimal($row['sumFloatCheques'] ?? null),
                    'uncashed_cheques' => $this->decimal($row['sumFloatNotCashedCheques'] ?? null),
                    'balance_type' => $this->text($row['CustType'] ?? null, 20),
                    'price_type' => $this->text($row['selectedPriceType'] ?? null, 30),
                ],
            ];
        }
        return ['rows' => array_values($result), 'received' => count($rows), 'skipped' => $skipped];
    }

    /** اطلاعات متنی را با حداکثر طول ستون همسان می‌کند؛ رشته خالی نامعلوم است. */
    private function text(mixed $value, int $limit): ?string
    {
        if (!is_string($value) && !is_int($value)) return null;
        $value = trim(str_replace("\0", '', (string) $value));
        if ($value === '' || !mb_check_encoding($value, 'UTF-8')) return null;
        return mb_substr($value, 0, $limit);
    }

    /** پرچم‌ها در هلو می‌توانند boolean یا رشته true/false باشند. */
    private function flag(mixed $value): ?bool
    {
        if (is_bool($value)) return $value;
        if (!is_string($value) && !is_int($value)) return null;
        return match (strtolower(trim((string) $value))) {
            'true', '1' => true, 'false', '0' => false, default => null,
        };
    }

    /** عدد اعشاری (حتی نمایش علمی) را بدون float arithmetic به DECIMAL(24,6) تبدیل می‌کند.
     * بیش از شش رقم کسری فقط وقتی صفر اضافی است قابل پذیرش است. */
    public function decimal(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
        if (is_float($value) && !is_finite($value)) return null;
        $value = trim(is_float($value) ? json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) : (string) $value);
        if (strlen($value) > 100 || !preg_match('/^([+-]?)(\d+)(?:\.(\d*))?(?:[eE]([+-]?\d{1,3}))?$/D', $value, $m)) return null;
        $frac = $m[3] ?? '';
        $digits = $m[2].$frac;
        $point = strlen($m[2]) + (int) ($m[4] ?? 0);
        if ($point < -100 || $point > 100) return null;
        if ($point <= 0) {
            $whole = '0';
            $tail = str_repeat('0', -$point).$digits;
        } elseif ($point >= strlen($digits)) {
            $whole = $digits.str_repeat('0', $point - strlen($digits));
            $tail = '';
        } else {
            $whole = substr($digits, 0, $point);
            $tail = substr($digits, $point);
        }
        $whole = ltrim($whole, '0') ?: '0';
        $tail = rtrim($tail, '0');
        if (strlen($whole) > 18 || strlen($tail) > 6) return null;
        return ($m[1] === '-' && ($whole !== '0' || $tail !== '') ? '-' : '').$whole.($tail === '' ? '' : '.'.$tail);
    }
}
