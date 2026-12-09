<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'gueltig_bis')) {
            Schema::table('users', function (Blueprint $table) {
                // Only set for auditors: the last day the access works.
                $table->date('gueltig_bis')->nullable()->after('rolle');
                $table->timestamp('einladung_angenommen_am')->nullable()->after('gueltig_bis');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'gueltig_bis')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['gueltig_bis', 'einladung_angenommen_am']);
            });
        }
    }
};
