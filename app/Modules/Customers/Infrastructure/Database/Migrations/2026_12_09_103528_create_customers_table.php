<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('customer_code', 30)->unique();

            // Identity
            $table->string('entity_type', 20)->default('unknown');
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('company_name', 200)->nullable();
            $table->string('display_name', 250);

            // Classification
            $table->foreignId('customer_type_id')
                ->nullable()
                ->constrained('customer_types')
                ->restrictOnDelete();

            $table->foreignId('acquisition_source_id')
                ->nullable()
                ->constrained('customer_sources')
                ->restrictOnDelete();

            $table->string('lifecycle_status', 30)
                ->default('unknown');

            // Ownership
            $table->foreignId('assigned_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('display_name');
            $table->index('entity_type');
            $table->index('customer_type_id');
            $table->index('acquisition_source_id');
            $table->index('assigned_user_id');
            $table->index(['is_active', 'lifecycle_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
