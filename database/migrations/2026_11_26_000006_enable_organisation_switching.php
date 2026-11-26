<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const KEYS = [
        'clients' => ['name'],
        'tasks' => ['name'],
        'work_jobs' => ['job_number'],
        'timesheet_weeks' => ['user_id', 'week_start'],
    ];

    public function up(): void
    {
        Schema::table('organisation_memberships', function (Blueprint $table) {
            $table->timestamp('accepted_at')->nullable();
        });
        DB::table('organisation_memberships')->update(['accepted_at' => now()]);
        Schema::table('timesheet_weeks', fn (Blueprint $table) => $table->index('user_id'));

        foreach (self::KEYS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                $table->unique(['organisation_id', ...$columns]);
                $table->dropUnique($columns);
            });
        }
    }

    public function down(): void
    {
        if (DB::table('organisations')->where('id', '!=', 1)->exists()) {
            throw new RuntimeException('Restore a pre-update backup to roll back an installation with multiple organisations.');
        }

        foreach (self::KEYS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                $table->unique($columns);
                $table->dropUnique(['organisation_id', ...$columns]);
            });
        }
        Schema::table('organisation_memberships', fn (Blueprint $table) => $table->dropColumn('accepted_at'));
    }
};
