<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('abn', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('timezone', 64)->default('Australia/Perth');
        });

        Schema::table('organisation_memberships', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable();
            $table->string('organisation_abn', 20)->nullable();
            $table->text('organisation_address')->nullable();
        });
        // Existing invoices keep the numbers already issued from their row ID.
        DB::table('invoices')->update(['number' => DB::raw('id')]);
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['organisation_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'number']);
            $table->dropColumn(['number', 'organisation_abn', 'organisation_address']);
        });
        Schema::table('organisation_memberships', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
        Schema::table('organisations', fn (Blueprint $table) => $table->dropColumn(['abn', 'address', 'timezone']));
    }
};
