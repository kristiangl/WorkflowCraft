<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the last API import or resync finished. Records not changed here since then follow WorkflowMax on the next resync.
        Schema::table('workflowmax_connections', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workflowmax_connections', function (Blueprint $table) {
            $table->dropColumn('last_synced_at');
        });
    }
};
