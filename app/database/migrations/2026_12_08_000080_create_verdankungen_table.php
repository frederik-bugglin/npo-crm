<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            // Below this total no thank-you letter is suggested (0 = every donation).
            $table->unsignedInteger('dank_ab_rappen')->default(0);
            // From this total the board thanks in person (call, visit) instead of a form letter; null = never.
            $table->unsignedInteger('dank_persoenlich_ab_rappen')->nullable();
        });

        // One thank-you per donor, covering all donations that were open at the time.
        Schema::create('verdankungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->string('art', 12); // brief | persoenlich
            $table->bigInteger('betrag_rappen');
            $table->string('notiz', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organisation_id', 'created_at']);
        });

        Schema::table('spenden', function (Blueprint $table) {
            $table->foreignId('verdankung_id')->nullable()->after('dank_status')->constrained('verdankungen')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('spenden', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verdankung_id');
        });
        Schema::dropIfExists('verdankungen');
        Schema::table('organisationen', function (Blueprint $table) {
            $table->dropColumn(['dank_ab_rappen', 'dank_persoenlich_ab_rappen']);
        });
    }
};
