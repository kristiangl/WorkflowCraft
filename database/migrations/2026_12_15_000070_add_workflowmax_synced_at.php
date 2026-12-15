<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the API import last ran, shown beside the resync button until the switch-over.
        Schema::table('workflowmax_connections', fn (Blueprint $table) => $table->timestamp('synced_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('workflowmax_connections', fn (Blueprint $table) => $table->dropColumn('synced_at'));
    }
};
