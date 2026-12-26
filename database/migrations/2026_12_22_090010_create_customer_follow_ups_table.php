<?php

declare(strict_types=1);

/**
 * پیگیری‌های فروش CRM: مسئول، موعد، موضوع، نتیجه و زمان انجام.
 * مستقل از هلو و از یادداشت‌های آزاد مشتری؛ برای گزارش کارهای عقب‌افتاده قابل استفاده است.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 200);
            $table->timestampTz('due_at');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('result')->nullable();
            $table->timestampsTz();
            $table->index(['customer_id', 'due_at']);
            $table->index(['assigned_user_id', 'completed_at', 'due_at'], 'customer_followup_assignee_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_follow_ups');
    }
};
