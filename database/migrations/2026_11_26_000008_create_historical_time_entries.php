<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('historical_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('job_task_id')->constrained();
            $table->string('source_id', 100);
            $table->date('entry_date');
            $table->unsignedSmallInteger('minutes');
            $table->boolean('is_billable');
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
            $table->unique(['organisation_id', 'source_id']);
            $table->index(['organisation_id', 'user_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_time_entries');
    }
};
