<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A private calendar address is a password in all but name, so it is stored encrypted.
            $table->text('calendar_url')->nullable();
        });
        Schema::table('organisation_memberships', function (Blueprint $table) {
            $table->foreignId('default_task_id')->nullable()->constrained('tasks')->nullOnDelete();
        });
        Schema::table('timesheet_entries', function (Blueprint $table) {
            $table->string('calendar_event', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('timesheet_entries', fn (Blueprint $table) => $table->dropColumn('calendar_event'));
        Schema::table('organisation_memberships', fn (Blueprint $table) => $table->dropConstrainedForeignId('default_task_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('calendar_url'));
    }
};
