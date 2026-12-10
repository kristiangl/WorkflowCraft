<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pay runs: each person's tax and super details, tax, super, net pay and leave on every payroll line, and a record of
 * which pay run paid each time entry and leave request, so time approved late is paid in the next run.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('organisation_memberships', function (Blueprint $table) {
            $table->boolean('tax_free_threshold')->default(true);
            $table->boolean('tax_resident')->default(true);
            $table->decimal('extra_tax_per_week', 10, 2)->default(0);
            $table->decimal('super_rate', 5, 2)->nullable();
            $table->string('super_fund_name')->nullable();
            $table->string('super_fund_usi', 30)->nullable();
            $table->string('super_member_number', 50)->nullable();
        });

        Schema::table('payroll_periods', fn (Blueprint $table) => $table->date('payment_date')->nullable());

        Schema::table('timesheet_entries', function (Blueprint $table) {
            $table->foreignId('payroll_period_id')->nullable()->constrained();
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignId('payroll_period_id')->nullable()->constrained();
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->json('earnings')->nullable();
            $table->decimal('ote_amount', 14, 2)->nullable();
            $table->decimal('tax_amount', 14, 2)->nullable();
            $table->decimal('tax_calculated', 14, 2)->nullable();
            $table->string('tax_basis')->nullable();
            $table->decimal('net_amount', 14, 2)->nullable();
            $table->decimal('super_rate', 5, 2)->nullable();
            $table->decimal('super_amount', 14, 2)->nullable();
            $table->string('super_fund')->nullable();
            $table->json('leave')->nullable();
        });

        // Periods locked before this change paid the approved time and leave dated within them.
        foreach (DB::table('payroll_periods')->whereNotNull('locked_at')->get() as $period) {
            DB::table('timesheet_entries')->whereNull('payroll_period_id')->whereBetween('entry_date', [$period->start_date, $period->end_date])
                ->whereIn('timesheet_week_id', DB::table('timesheet_weeks')->where('organisation_id', $period->organisation_id)->where('status', 'approved')->select('id'))
                ->update(['payroll_period_id' => $period->id]);
            DB::table('leave_requests')->whereNull('payroll_period_id')->where('organisation_id', $period->organisation_id)->where('status', 'approved')
                ->whereBetween('leave_date', [$period->start_date, $period->end_date])->update(['payroll_period_id' => $period->id]);
        }
    }

    public function down(): void
    {
        Schema::table('payroll_lines', fn (Blueprint $table) => $table->dropColumn(['earnings', 'ote_amount', 'tax_amount', 'tax_calculated', 'tax_basis', 'net_amount', 'super_rate', 'super_amount', 'super_fund', 'leave']));
        Schema::table('leave_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('payroll_period_id'));
        Schema::table('timesheet_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('payroll_period_id'));
        Schema::table('payroll_periods', fn (Blueprint $table) => $table->dropColumn('payment_date'));
        Schema::table('organisation_memberships', fn (Blueprint $table) => $table->dropColumn(['tax_free_threshold', 'tax_resident', 'extra_tax_per_week', 'super_rate', 'super_fund_name', 'super_fund_usi', 'super_member_number']));
    }
};
