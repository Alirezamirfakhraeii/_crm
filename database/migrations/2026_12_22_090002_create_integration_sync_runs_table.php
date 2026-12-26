<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_connection_id')->constrained()->restrictOnDelete();
            $table->string('resource', 50);
            $table->string('status', 20);
            $table->timestampTz('source_observed_at')->nullable();
            $table->string('source_hash', 64)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('rows_processed')->default(0);
            $table->string('error_code', 100)->nullable();
            $table->timestampsTz();
            $table->index(['integration_connection_id', 'resource', 'status', 'source_observed_at'], 'integration_sync_resource_status_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_sync_runs');
    }
};
