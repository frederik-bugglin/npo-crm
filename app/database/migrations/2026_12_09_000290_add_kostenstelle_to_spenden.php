<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('spenden', 'kostenstelle_id')) {
            Schema::table('spenden', function (Blueprint $table) {
                $table->foreignId('kostenstelle_id')->nullable()->constrained('kostenstellen')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('spenden', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kostenstelle_id');
        });
    }
};
