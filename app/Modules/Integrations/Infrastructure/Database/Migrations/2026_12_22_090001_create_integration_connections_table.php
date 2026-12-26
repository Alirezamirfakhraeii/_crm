<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('system', 50);
            $table->string('instance_key', 100);
            $table->string('name');
            $table->boolean('is_enabled')->default(true);
            $table->timestampsTz();
            $table->unique(['system', 'instance_key'], 'integration_connection_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_connections');
    }
};
