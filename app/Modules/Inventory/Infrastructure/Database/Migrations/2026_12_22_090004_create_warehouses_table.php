<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integration_connection_id')->constrained()->restrictOnDelete();
            $table->string('external_erp_code', 191);
            $table->string('name');
            $table->boolean('is_present')->default(true);
            $table->boolean('include_in_total')->default(false);
            $table->boolean('is_price_reference')->default(false);
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();
            $table->unique(['integration_connection_id', 'external_erp_code'], 'warehouse_external_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
