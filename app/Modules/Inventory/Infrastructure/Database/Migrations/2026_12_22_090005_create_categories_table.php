<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('external_erp_code', 191);
            $table->string('name');
            $table->boolean('is_present')->default(true);
            $table->timestampsTz();
            $table->unique(['warehouse_id', 'external_erp_code'], 'category_external_identity');
            $table->unique(['id', 'warehouse_id'], 'category_warehouse_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
