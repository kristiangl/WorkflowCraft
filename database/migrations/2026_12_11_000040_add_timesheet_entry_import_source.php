<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The WorkflowMax ID of an imported entry that was moved onto a timesheet, so importing again can't duplicate it.
        Schema::table('timesheet_entries', function (Blueprint $table) {
            $table->string('import_source', 100)->nullable();
            $table->index('import_source');
        });
    }

    public function down(): void
    {
        Schema::table('timesheet_entries', function (Blueprint $table) {
            $table->dropIndex(['import_source']);
            $table->dropColumn('import_source');
        });
    }
};
