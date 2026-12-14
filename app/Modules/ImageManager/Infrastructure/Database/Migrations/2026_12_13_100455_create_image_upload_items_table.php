<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_upload_items', function (Blueprint $table) {
            $table->id();

            $table->uuid('uuid')->unique();

            $table->foreignId('batch_id')
                ->constrained('image_upload_batches')
                ->cascadeOnDelete();

            $table->foreignId('product_image_id')
                ->nullable()
                ->constrained('product_images')
                ->nullOnDelete();

            $table->string('code', 100)->nullable();

            $table->string('original_name');

            $table->string('original_mime_type', 100);

            $table->string('original_path', 1024)
                ->nullable();

            $table->string('optimized_path', 1024)
                ->nullable();

            $table->unsignedBigInteger('original_size');

            $table->unsignedBigInteger('optimized_size')
                ->nullable();

            $table->unsignedInteger('width')->nullable();

            $table->unsignedInteger('height')->nullable();

            $table->string('checksum', 64)->nullable();

            $table->string('status', 30)
                ->default('uploaded')
                ->index();

            $table->text('error_message')->nullable();

            $table->unsignedInteger('attempts')->default(0);

            $table->timestamp('processed_at')->nullable();

            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->unique(['batch_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_upload_items');
    }
};
