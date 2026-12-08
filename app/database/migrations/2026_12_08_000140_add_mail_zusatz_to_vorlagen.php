<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null: the built-in sentence applies; an empty string: deliberately none.
        Schema::table('vorlagen', fn (Blueprint $table) => $table->text('mail_zusatz')->nullable());
    }

    public function down(): void
    {
        Schema::table('vorlagen', fn (Blueprint $table) => $table->dropColumn('mail_zusatz'));
    }
};
