<?php

declare(strict_types=1);

/**
 * ثبت فراداده درخواست‌های خروجی به ERP و اطلاعات تشخیصی خلاصه‌شده هر بررسی.
 * جداول موجودی، مشتریان و قیمت را تغییر نمی‌دهد. هیچ بدنه درخواست/پاسخ،
 * توکن، رمز، URL کامل یا اطلاعات مشتری ذخیره نمی‌شود.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ایجاد جدول گزارش و ستون JSON اختیاری برای نتیجه بررسی وب‌هوک. */
    public function up(): void
    {
        Schema::create('integration_api_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('system', 50);
            $table->string('instance_key', 100);
            $table->string('endpoint', 100);
            $table->string('method', 10);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at');
            $table->index(['system', 'instance_key', 'finished_at'], 'integration_api_source_time');
            $table->index('finished_at', 'integration_api_retention_time');
        });
        Schema::table('integration_sync_runs', function (Blueprint $table): void {
            $table->json('details')->nullable();
            $table->index(['integration_connection_id', 'resource', 'id'], 'integration_sync_resource_latest');
        });
    }

    /** بازگردانی فقط ساختار اضافه‌شده در این مرحله؛ تاریخچه قبلی حفظ می‌شود. */
    public function down(): void
    {
        Schema::table('integration_sync_runs', function (Blueprint $table): void {
            $table->dropIndex('integration_sync_resource_latest');
            $table->dropColumn('details');
        });
        Schema::dropIfExists('integration_api_requests');
    }
};
