<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class IntegrationConnection extends Model
{
    protected $table = 'integration_connections';

    protected $fillable = [
        'system',
        'instance_key',
        'name',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    /** @return HasMany<IntegrationSyncRun, $this> */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(IntegrationSyncRun::class, 'integration_connection_id');
    }
}
