<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('timesheet_entries', fn (Blueprint $table) => $table->boolean('is_ordinary')->default(true));

        Schema::create('leave_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->date('effective_from');
            $table->decimal('ordinary_hours_per_year', 8, 2);
            $table->decimal('hours_per_leave_day', 4, 2);
            $table->decimal('annual_leave_days', 6, 2);
            $table->decimal('personal_leave_days', 6, 2);
            $table->timestamps();
            $table->unique(['organisation_id', 'user_id', 'effective_from']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->date('leave_date');
            $table->enum('leave_type', ['annual', 'personal', 'unpaid']);
            $table->decimal('hours', 4, 2);
            $table->enum('status', ['submitted', 'approved', 'declined'])->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->decimal('pay_rate', 10, 2)->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'leave_date', 'status']);
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['organisation_id', 'start_date', 'end_date']);
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_period_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('staff_name');
            $table->decimal('worked_hours', 8, 2);
            $table->decimal('ordinary_hours', 8, 2);
            $table->decimal('paid_leave_hours', 8, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->unique(['payroll_period_id', 'user_id']);
        });

        Schema::create('leave_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('payroll_period_id')->nullable()->constrained();
            $table->enum('leave_type', ['annual', 'personal']);
            $table->enum('kind', ['accrual', 'usage', 'adjustment']);
            $table->decimal('hours', 12, 6);
            $table->string('reason');
            $table->timestamp('created_at');
            $table->index(['organisation_id', 'user_id', 'leave_type']);
        });
    }

    public function down(): void
    {
        foreach (['leave_ledger_entries', 'payroll_lines', 'payroll_periods', 'leave_requests', 'leave_entitlements'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('timesheet_entries', fn (Blueprint $table) => $table->dropColumn('is_ordinary'));
    }
};
