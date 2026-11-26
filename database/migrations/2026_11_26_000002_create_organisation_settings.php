<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamp('workflowmax_imported_at')->nullable();
            $table->timestamps();
        });

        DB::table('organisations')->insert(['id' => 1]);

        Schema::table('job_tasks', function (Blueprint $table) {
            $table->boolean('is_billable')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('job_tasks', fn (Blueprint $table) => $table->dropColumn('is_billable'));
        Schema::dropIfExists('organisations');
    }
};
