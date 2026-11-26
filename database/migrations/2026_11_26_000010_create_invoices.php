<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('work_job_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->uuid('request_key');
            $table->string('client_name');
            $table->string('organisation_name');
            $table->enum('mode', ['actual', 'fixed']);
            $table->enum('status', ['draft', 'approved', 'paid', 'void'])->default('draft');
            $table->date('cutoff_date')->nullable();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'request_key']);
            $table->index(['organisation_id', 'status']);
        });

        foreach (['timesheet_entries', 'job_expenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            });
        }

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('timesheet_entry_id')->nullable()->constrained();
            $table->foreignId('job_expense_id')->nullable()->constrained();
            $table->text('description');
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedTinyInteger('gst_rate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        foreach (['timesheet_entries', 'job_expenses'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('invoice_id'));
        }
        Schema::dropIfExists('invoices');
    }
};
