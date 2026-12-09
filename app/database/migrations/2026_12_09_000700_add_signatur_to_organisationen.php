<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organisationen', 'signatur')) {
            Schema::table('organisationen', function (Blueprint $table) {
                // Certificate and private key for signing PDFs, encrypted with APP_KEY.
                $table->text('signatur')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('signatur'));
    }
};
