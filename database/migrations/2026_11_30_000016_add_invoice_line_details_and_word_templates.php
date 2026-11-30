<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Structured line details, so invoice templates can show tasks, hours, rates and quantities.
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('kind', 20)->nullable();
            $table->foreignId('job_task_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('minutes')->nullable();
            $table->decimal('quantity', 14, 4)->nullable();
            $table->bigInteger('unit_cents')->nullable();
            $table->text('note')->nullable();
        });

        // An uploaded Word (.docx) layout with merge fields.
        Schema::table('document_templates', fn (Blueprint $table) => $table->string('docx_path')->nullable());
    }

    public function down(): void
    {
        Schema::table('document_templates', fn (Blueprint $table) => $table->dropColumn('docx_path'));
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_task_id');
            $table->dropColumn(['kind', 'minutes', 'quantity', 'unit_cents', 'note']);
        });
    }
};
