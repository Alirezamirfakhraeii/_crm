<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->foreign(['category_id', 'warehouse_id'], 'item_category_warehouse_fk')
                ->references(['id', 'warehouse_id'])->on('categories')->restrictOnDelete();
            $table->string('external_erp_code', 191);
            $table->string('external_article_id', 100)->nullable();
            $table->string('source_name');
            $table->string('unit_erp_code', 191)->nullable();
            $table->string('unit_name', 100)->nullable();
            $table->decimal('quantity', 18, 4)->nullable();
            $table->decimal('quantity_cartons', 18, 4)->nullable();
            $table->decimal('quantity_retail', 18, 4)->nullable();
            $table->decimal('quantity_all_invoices', 18, 4)->nullable();
            $table->decimal('count_in_carton', 18, 4)->nullable();
            $table->decimal('count_in_package', 18, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_service')->default(false);
            $table->boolean('is_present')->default(true);
            $table->timestampTz('external_updated_at')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->foreignId('last_seen_sync_run_id')->nullable()->constrained('integration_sync_runs')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['warehouse_id', 'external_erp_code'], 'product_item_external_identity');
            // Code may be duplicated inside a warehouse; never collapse by product_id alone.
            $table->index(['product_id', 'warehouse_id', 'is_present'], 'product_item_catalog_lookup');
            $table->index(['warehouse_id', 'is_present', 'product_id'], 'product_item_warehouse_lookup');
            $table->index(['category_id', 'warehouse_id'], 'product_item_category_lookup');
            $table->index('last_seen_sync_run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_items');
    }
};
