<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            // Shared hosting limits outgoing mail per hour; the queue stays below this number.
            $table->unsignedInteger('mail_limit_stunde')->default(100);
        });

        // One letter to one contact, sent by e-mail through the queue or printed for the post.
        Schema::create('sendungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->foreignId('kontakt_id')->constrained('kontakte');
            $table->string('art', 30); // beitragsrechnung | mahnung | dankesbrief
            $table->string('bezug_typ', 40);
            $table->unsignedBigInteger('bezug_id');
            $table->string('kanal', 10); // email | post
            $table->string('status', 20); // wartend | gesendet | fehler | gedruckt | ruecklaeufer
            $table->string('email')->nullable();
            $table->unsignedTinyInteger('versuche')->default(0);
            $table->string('fehler', 500)->nullable();
            $table->timestamp('gesendet_am')->nullable();
            $table->timestamps();
            $table->index(['organisation_id', 'status', 'kanal']);
            $table->index(['bezug_typ', 'bezug_id', 'art']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sendungen');
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('mail_limit_stunde'));
    }
};
