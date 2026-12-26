<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * مدل تاریخچه اجراهای مشترک: inventory برای واردات موجودی و health برای مانیتورینگ.
 * details تنها نتیجه خلاصه و غیرمحرمانه تشخیص وب‌هوک را نگه می‌دارد.
 */
final class IntegrationSyncRun extends Model
{
    protected $table = 'integration_sync_runs';

    protected $fillable = [
        'integration_connection_id',
        'resource',
        'status',
        'source_observed_at',
        'source_hash',
        'started_at',
        'finished_at',
        'rows_processed',
        'error_code',
        'details',
    ];

    protected function casts(): array
    {
        return [
            'source_observed_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'rows_processed' => 'integer',
            'details' => 'array',
        ];
    }

    /** @return BelongsTo<IntegrationConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(IntegrationConnection::class, 'integration_connection_id');
    }
}
