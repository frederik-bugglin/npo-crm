<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('verlaufseintraege')) {
            Schema::create('verlaufseintraege', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('kontakt_id')->constrained('kontakte');
                $table->date('datum');
                $table->string('art', 20);
                $table->text('text');
                // At most one file per entry, stored like receipts.
                $table->string('anhang_name', 200)->nullable();
                $table->string('anhang_pfad', 255)->nullable();
                $table->string('anhang_mime', 100)->nullable();
                $table->unsignedInteger('anhang_bytes')->nullable();
                $table->char('anhang_sha256', 64)->nullable();
                $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['organisation_id', 'kontakt_id', 'datum']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('verlaufseintraege');
    }
};
