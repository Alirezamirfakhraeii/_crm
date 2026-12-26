<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_item_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 20, 4)->nullable();
            $table->char('currency', 3)->default('IRR');
            $table->timestampsTz();
            $table->unique(['product_item_id', 'type', 'currency'], 'product_price_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
    }
};
