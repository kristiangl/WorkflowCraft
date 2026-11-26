<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('title', 160)->nullable();
            $table->text('footer')->nullable();
            $table->string('colour', 6)->default('101C2D');
            $table->timestamps();
            $table->unique(['organisation_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
