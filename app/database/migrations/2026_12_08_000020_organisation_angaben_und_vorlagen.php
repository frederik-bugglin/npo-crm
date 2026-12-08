<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisationen', function (Blueprint $table) {
            $table->string('adresszusatz')->nullable();
            $table->string('strasse')->nullable();
            $table->string('plz', 10)->nullable();
            $table->string('ort')->nullable();
            $table->string('email')->nullable();
            $table->string('telefon', 40)->nullable();
            $table->string('website')->nullable();
            $table->string('uid', 20)->nullable();
            // Account for payments; a QR-IBAN additionally allows QR references.
            $table->string('iban', 34)->nullable();
            $table->string('qr_iban', 34)->nullable();
            $table->string('unterschrift_name')->nullable();
            $table->string('unterschrift_funktion')->nullable();
            // Logo, fonts, colour, layout of all documents (see App\Support\Erscheinungsbild).
            $table->json('erscheinungsbild')->nullable();
        });

        // Texts of letters and e-mails per document type and language. Missing rows fall back to
        // the built-in defaults, so an untouched installation works out of the box.
        Schema::create('vorlagen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisationen');
            $table->string('art', 40);
            $table->string('sprache', 2)->default('de');
            $table->string('betreff');
            $table->text('text');
            $table->timestamps();
            $table->unique(['organisation_id', 'art', 'sprache']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vorlagen');
        Schema::table('organisationen', function (Blueprint $table) {
            $table->dropColumn(['adresszusatz', 'strasse', 'plz', 'ort', 'email', 'telefon', 'website', 'uid', 'iban', 'qr_iban', 'unterschrift_name', 'unterschrift_funktion', 'erscheinungsbild']);
        });
    }
};
