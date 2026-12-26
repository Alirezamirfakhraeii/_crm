<?php

declare(strict_types=1);

/**
 * پروفایل آخرین داده دریافت‌شده از هلو، متصل به هویت خارجی قبلی مشتری.
 * اطلاعات اختصاصی CRM در customers/contacts/addresses دست‌نخورده می‌ماند.
 * پول به صورت decimal ذخیره می‌شود، نه float؛ هیچ داده خام JSON محرمانه ذخیره نمی‌شود.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_holoo_profiles', function (Blueprint $table): void {
            $table->foreignId('customer_identity_id')->primary()->constrained('customer_identities')->restrictOnDelete();
            $table->string('name', 250);
            $table->string('entity_type', 20)->default('unknown');
            $table->string('mobile', 255)->nullable();
            $table->string('phone', 255)->nullable();
            $table->string('fax', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('job', 200)->nullable();
            $table->boolean('is_purchaser')->default(true);
            $table->boolean('is_seller')->nullable();
            $table->boolean('is_blacklisted')->nullable();
            $table->decimal('balance', 24, 6)->nullable();
            $table->decimal('credit', 24, 6)->nullable();
            $table->decimal('floating_cheques', 24, 6)->nullable();
            $table->decimal('uncashed_cheques', 24, 6)->nullable();
            $table->string('balance_type', 20)->nullable();
            $table->string('price_type', 30)->nullable();
            $table->timestampTz('last_synced_at');
            $table->timestampsTz();
            $table->index(['province', 'city']);
            $table->index('is_blacklisted');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_holoo_profiles');
    }
};
