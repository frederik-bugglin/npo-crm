<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'einladung_nonce')) {
            Schema::table('users', function (Blueprint $table) {
                // Rotated with every new link and every lock, so older links stop working.
                $table->string('einladung_nonce', 32)->nullable()->after('einladung_angenommen_am');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'einladung_nonce')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('einladung_nonce'));
        }
    }
};
