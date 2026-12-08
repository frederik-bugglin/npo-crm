<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('buchungen')) {
            Schema::create('buchungen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                $table->foreignId('geschaeftsjahr_id')->constrained('geschaeftsjahre');
                // Consecutive voucher number within the financial year.
                $table->unsignedInteger('nummer');
                $table->date('datum');
                $table->string('text', 200);
                // What caused an automatic booking (donation, fee payment, ...); null for manual bookings.
                $table->string('quelle_type', 60)->nullable();
                $table->unsignedBigInteger('quelle_id')->nullable();
                $table->foreignId('storno_von_id')->nullable()->constrained('buchungen');
                // Reserved for VAT; not used yet.
                $table->string('mwst_code', 10)->nullable();
                $table->foreignId('erfasst_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['geschaeftsjahr_id', 'nummer']);
                $table->index(['organisation_id', 'datum']);
                $table->index(['quelle_type', 'quelle_id']);
            });
        }

        if (! Schema::hasTable('buchungszeilen')) {
            Schema::create('buchungszeilen', function (Blueprint $table) {
                $table->id();
                $table->foreignId('buchung_id')->constrained('buchungen')->cascadeOnDelete();
                $table->foreignId('konto_id')->constrained('konten');
                $table->unsignedBigInteger('soll_rappen')->default(0);
                $table->unsignedBigInteger('haben_rappen')->default(0);
                $table->index('konto_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buchungszeilen');
        Schema::dropIfExists('buchungen');
    }
};
