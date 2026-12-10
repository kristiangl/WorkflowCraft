<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How many days a timesheet covers: 7 for a week, 14 for a fortnight (or 7 where a fortnight met an existing week).
        Schema::table('timesheet_weeks', fn (Blueprint $table) => $table->unsignedTinyInteger('days')->default(7));
    }

    public function down(): void
    {
        Schema::table('timesheet_weeks', fn (Blueprint $table) => $table->dropColumn('days'));
    }
};
