<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organisationen', 'zahlenformat')) {
            Schema::table('organisationen', function (Blueprint $table) {
                // ch: 1'250.00, de: 1.250,00
                $table->string('zahlenformat', 2)->default('ch');
            });
            DB::table('organisationen')->whereIn('land', ['DE', 'AT'])->update(['zahlenformat' => 'de']);
        }
    }

    public function down(): void
    {
        Schema::table('organisationen', fn (Blueprint $table) => $table->dropColumn('zahlenformat'));
    }
};
