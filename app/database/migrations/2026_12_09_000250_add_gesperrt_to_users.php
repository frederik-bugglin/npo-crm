<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'gesperrt_am')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('gesperrt_am')->nullable()->after('einladung_angenommen_am');
            });
        }
        // People who existed before invitations count as having accepted theirs.
        DB::table('users')->whereNull('einladung_angenommen_am')->where('rolle', '!=', 'revision')
            ->update(['einladung_angenommen_am' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'gesperrt_am')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('gesperrt_am'));
        }
    }
};
