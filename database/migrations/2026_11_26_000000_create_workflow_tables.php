<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('staff');
            $table->boolean('is_active')->default(true);
            $table->decimal('base_pay_rate', 10, 2)->default(0);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('work_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_number', 50)->unique();
            $table->foreignId('client_id')->constrained();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('location')->nullable();
            $table->enum('billing_type', ['time_and_materials', 'fixed_fee'])->default('time_and_materials');
            $table->decimal('budget_hours', 10, 2)->nullable();
            $table->decimal('budget_amount', 12, 2)->nullable();
            $table->decimal('hours_used', 10, 2)->default(0);
            $table->enum('state', ['active', 'on_hold', 'completed', 'cancelled'])->default('active');
            $table->boolean('show_on_dashboard')->default(true);
            $table->timestamps();
            $table->index(['show_on_dashboard', 'state']);
        });

        Schema::create('job_status_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('status_label', 100)->nullable();
            $table->text('note');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['work_job_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_status_updates');
        Schema::dropIfExists('work_jobs');
        Schema::dropIfExists('clients');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'is_active', 'base_pay_rate']));
    }
};
