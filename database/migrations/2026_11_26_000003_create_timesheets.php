<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('timesheet_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->date('week_start');
            $table->enum('status', ['draft', 'submitted', 'returned', 'approved'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'week_start']);
            $table->index(['status', 'week_start']);
        });

        Schema::create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_task_id')->constrained();
            $table->date('entry_date');
            $table->decimal('hours', 4, 2);
            $table->text('notes')->nullable();
            $table->boolean('is_billable');
            $table->decimal('pay_rate', 10, 2);
            $table->decimal('billable_rate', 10, 2);
            $table->decimal('multiplier', 3, 2)->default(1);
            $table->boolean('multiply_billable')->default(false);
            $table->timestamps();
            $table->index(['timesheet_week_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_entries');
        Schema::dropIfExists('timesheet_weeks');
    }
};
