<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();

            $table->uuid('uuid')->unique();

            $table->string('code', 100)->unique();

            $table->string('original_name')->nullable();

            $table->string('file_name');

            $table->string('disk', 50);

            $table->string('storage_path', 1024);

            $table->string('mime_type', 100)
                ->default('image/webp');

            $table->unsignedBigInteger('original_size')
                ->nullable();

            $table->unsignedBigInteger('optimized_size');

            $table->unsignedInteger('width');

            $table->unsignedInteger('height');

            $table->string('checksum', 64)->index();

            $table->string('status', 30)
                ->default('pending')
                ->index();

            $table->foreignId('uploaded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('deleted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->softDeletes();

            $table->unique(['disk', 'storage_path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
    }
};
