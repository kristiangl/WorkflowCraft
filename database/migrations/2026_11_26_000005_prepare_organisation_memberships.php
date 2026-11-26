<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organisation_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('staff');
            $table->decimal('base_pay_rate', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['organisation_id', 'user_id']);
        });

        DB::table('organisation_memberships')->insertUsing(
            ['organisation_id', 'user_id', 'role', 'base_pay_rate', 'created_at', 'updated_at'],
            DB::table('users')->selectRaw('?, id, role, base_pay_rate, created_at, updated_at', [1]),
        );

        foreach (['clients', 'tasks', 'work_jobs', 'timesheet_weeks'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('organisation_id')->default(1)->constrained();
                $table->index('organisation_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['timesheet_weeks', 'work_jobs', 'tasks', 'clients'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['organisation_id']);
                $table->dropIndex(['organisation_id']);
                $table->dropColumn('organisation_id');
            });
        }

        Schema::dropIfExists('organisation_memberships');
    }
};
