<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A layout designed in WorkflowCraft (page settings and blocks) and its logo. See InvoiceLayout.
        Schema::table('document_templates', function (Blueprint $table) {
            $table->json('layout')->nullable();
            $table->string('logo_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_templates', fn (Blueprint $table) => $table->dropColumn(['layout', 'logo_path']));
    }
};
