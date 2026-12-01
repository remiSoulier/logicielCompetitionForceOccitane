<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The referees' secret link is gone: they connect with single-use access
 * codes (page Accès).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('jeton_arbitres');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->string('jeton_arbitres', 40)->nullable()->after('nombre_arbitres');
        });
    }
};
