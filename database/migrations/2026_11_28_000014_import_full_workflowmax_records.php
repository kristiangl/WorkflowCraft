<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Links imported rows to their source IDs so a later import of the same export adds only what is missing.
        Schema::create('external_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->string('source', 30);
            $table->string('source_type', 50);
            $table->string('source_id', 100);
            $table->string('model_type', 100);
            $table->unsignedBigInteger('model_id');
            $table->timestamps();
            $table->unique(['organisation_id', 'source', 'source_type', 'source_id'], 'external_references_source_unique');
            $table->index(['model_type', 'model_id']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('email')->nullable();
            $table->string('phone', 100)->nullable();
            $table->string('website')->nullable();
            $table->string('abn', 20)->nullable();
            $table->string('acn', 20)->nullable();
            $table->json('details')->nullable();
        });

        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('position')->nullable();
            $table->string('salutation')->nullable();
            $table->string('addressee')->nullable();
            $table->string('phone', 100)->nullable();
            $table->string('mobile', 100)->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('client_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('line1')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 100)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->string('country', 100)->nullable();
            $table->timestamps();
        });

        Schema::table('work_jobs', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->string('client_order_number')->nullable();
            $table->string('category')->nullable();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('client_contacts')->nullOnDelete();
            $table->json('details')->nullable();
        });

        Schema::table('tasks', fn (Blueprint $table) => $table->json('details')->nullable());
        Schema::table('job_tasks', fn (Blueprint $table) => $table->text('description')->nullable());

        Schema::create('job_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('custom_rate', 10, 2)->nullable();
            $table->timestamps();
            $table->unique(['work_job_id', 'user_id']);
        });

        Schema::create('job_task_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('allocated_minutes')->default(0);
            $table->timestamps();
            $table->unique(['job_task_id', 'user_id']);
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->string('name');
            $table->string('type', 50);
            $table->json('options')->nullable();
            $table->boolean('for_clients')->default(false);
            $table->boolean('for_jobs')->default(false);
            $table->timestamps();
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->string('model_type', 100);
            $table->unsignedBigInteger('model_id');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['custom_field_id', 'model_type', 'model_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            // Issued numbers from another system, such as WorkflowMax's "2024-0012".
            $table->string('reference', 50)->nullable();
            $table->text('description')->nullable();
            // GST exactly as issued, when it differs from WorkflowCraft's own rounding.
            $table->bigInteger('gst_cents')->nullable();
            $table->unique(['organisation_id', 'reference']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->foreignId('work_job_id')->nullable()->change());
        // Credits and discounts are negative lines.
        Schema::table('invoice_items', fn (Blueprint $table) => $table->bigInteger('amount_cents')->change());

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->bigInteger('amount_cents');
            $table->string('reference')->nullable();
            $table->timestamps();
            $table->index(['invoice_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'reference']);
            $table->dropColumn(['reference', 'description', 'gst_cents']);
        });
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('job_task_allocations');
        Schema::dropIfExists('job_staff');
        Schema::table('job_tasks', fn (Blueprint $table) => $table->dropColumn('description'));
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('details'));
        Schema::table('work_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
            $table->dropColumn(['description', 'client_order_number', 'category', 'start_date', 'due_date', 'completed_at', 'details']);
        });
        Schema::dropIfExists('client_addresses');
        Schema::dropIfExists('client_contacts');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['email', 'phone', 'website', 'abn', 'acn', 'details']));
        Schema::dropIfExists('external_references');
    }
};
