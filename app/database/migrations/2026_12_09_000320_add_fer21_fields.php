<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Share of an expense account per function in percent, e.g. {"leistung": 70, "administration": 30}.
        Schema::table('konten', fn (Blueprint $t) => $t->json('funktionen')->nullable());
        // A cost centre with a function overrides the account's split, e.g. a project is service delivery.
        Schema::table('kostenstellen', fn (Blueprint $t) => $t->string('funktion', 20)->nullable());
        Schema::table('geschaeftsjahre', function (Blueprint $t) {
            $t->text('anhang')->nullable();
            $t->text('leistungsbericht')->nullable();
        });
        DB::table('konten')->where('art', 'aufwand')->where('nummer', 'like', '4%')->update(['funktionen' => json_encode(['leistung' => 100])]);
    }

    public function down(): void
    {
        Schema::table('geschaeftsjahre', fn (Blueprint $t) => $t->dropColumn(['anhang', 'leistungsbericht']));
        Schema::table('kostenstellen', fn (Blueprint $t) => $t->dropColumn('funktion'));
        Schema::table('konten', fn (Blueprint $t) => $t->dropColumn('funktionen'));
    }
};
