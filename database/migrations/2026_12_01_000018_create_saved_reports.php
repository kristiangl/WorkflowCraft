<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->string('type', 30);
            // Fields, criteria, date range, sorting and grouping. See ReportCatalogue.
            $table->json('definition');
            $table->json('viewer_ids')->nullable();
            // What members the report is shared with may change: nothing, or the date range.
            $table->string('viewer_access', 10)->default('none');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
