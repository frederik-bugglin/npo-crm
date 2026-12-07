<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit log: who changed which personal or financial record, when, and how.
        Schema::create('protokoll', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->nullable()->constrained('organisationen');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('aktion', 40);
            $table->string('objekt_typ', 60);
            $table->unsignedBigInteger('objekt_id')->nullable();
            $table->string('bezeichnung')->nullable();
            $table->json('aenderungen')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['objekt_typ', 'objekt_id']);
            $table->index(['organisation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protokoll');
    }
};
