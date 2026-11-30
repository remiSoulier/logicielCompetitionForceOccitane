<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Theme of an organiser, applied to their competitions (administration,
 * screens, OBS banner, rankings): club name, main colour and logo. The logo
 * is kept in the database (saved with it, survives Docker rebuilds).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme_nom', 60)->nullable()->after('role');
            $table->string('theme_couleur', 7)->nullable()->after('theme_nom');
            $table->mediumText('theme_logo')->nullable()->after('theme_couleur');
            $table->string('theme_logo_type', 20)->nullable()->after('theme_logo');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['theme_nom', 'theme_couleur', 'theme_logo', 'theme_logo_type']);
        });
    }
};
