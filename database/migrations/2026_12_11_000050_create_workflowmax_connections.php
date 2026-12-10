<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One WorkflowMax API connection per organisation. Secrets and tokens are stored encrypted.
        Schema::create('workflowmax_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained();
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->string('account_id', 100)->nullable();
            $table->string('account_name')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflowmax_connections');
    }
};
