<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('job_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('work_job_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->date('expense_date');
            $table->string('description');
            $table->string('supplier')->nullable();
            $table->decimal('cost_amount', 12, 2);
            $table->decimal('billable_amount', 12, 2);
            $table->boolean('is_billable')->default(true);
            $table->string('receipt_path')->nullable();
            $table->enum('status', ['submitted', 'approved', 'returned'])->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'work_job_id', 'status', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_expenses');
    }
};
