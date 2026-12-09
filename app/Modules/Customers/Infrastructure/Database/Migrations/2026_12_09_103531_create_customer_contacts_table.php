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
        Schema::create('customer_contacts', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->cascadeOnDelete();

            $table->string('type', 30);
            $table->string('label', 100)->nullable();

            $table->string('value', 255);
            $table->string('normalized_value', 255);

            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['customer_id', 'type', 'normalized_value'],
                'customer_contacts_value_unique'
            );

            $table->index(['type', 'normalized_value']);
        });

        DB::statement('
            CREATE UNIQUE INDEX customer_contacts_primary_unique
            ON customer_contacts (customer_id, type)
            WHERE is_primary = true
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contacts');
    }
};
