<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_identities', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->restrictOnDelete();

            $table->string('system', 50);
            $table->string('instance_key', 100);
            $table->string('external_id', 191);
            $table->string('external_code', 100)->nullable();

            $table->timestamp('external_updated_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['system', 'instance_key', 'external_id'],
                'customer_identities_external_unique'
            );

            $table->index('customer_id');
            $table->index(['system', 'last_synced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_identities');
    }
};
