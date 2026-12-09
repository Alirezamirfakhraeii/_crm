<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->cascadeOnDelete();

            $table->string('title', 100)->nullable();
            $table->string('type', 30)->default('other');

            $table->char('country_code', 2)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();

            $table->text('address');
            $table->string('postal_code', 20)->nullable();

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->boolean('is_primary')->default(false);

            $table->timestamps();

            $table->index(['country_code', 'province', 'city']);
            $table->index('customer_id');
        });

        DB::statement('
            CREATE UNIQUE INDEX customer_addresses_primary_unique
            ON customer_addresses (customer_id, type)
            WHERE is_primary = true
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
    }
};
