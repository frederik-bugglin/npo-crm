<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('belege')) {
            Schema::create('belege', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organisation_id')->constrained('organisationen');
                // Set once the receipt belongs to an entry; invoices and expenses may come first.
                $table->foreignId('buchung_id')->nullable()->constrained('buchungen');
                $table->string('dateiname', 200);
                $table->string('pfad', 255);
                $table->string('mime', 100);
                $table->unsignedInteger('bytes');
                // Fingerprint of the stored file: shows that it has not changed since upload.
                $table->char('sha256', 64);
                $table->foreignId('hochgeladen_von')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['organisation_id', 'buchung_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('belege');
    }
};
