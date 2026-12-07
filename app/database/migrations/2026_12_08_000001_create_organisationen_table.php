<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisationen', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('land', 2)->default('CH');
            $table->string('waehrung', 3)->default('CHF');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->after('id')->constrained('organisationen');
            $table->string('rolle')->default('lesen')->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisation_id');
            $table->dropColumn('rolle');
        });
        Schema::dropIfExists('organisationen');
    }
};
