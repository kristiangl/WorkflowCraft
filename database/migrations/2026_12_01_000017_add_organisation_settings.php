<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Numbering, invoicing, time and security preferences. See Organisation::SETTINGS for keys and defaults.
        Schema::table('organisations', fn (Blueprint $table) => $table->json('settings')->nullable());
    }

    public function down(): void
    {
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn('settings'));
    }
};
