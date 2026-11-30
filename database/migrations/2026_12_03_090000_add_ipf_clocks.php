<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPF clocks: one minute to start the attempt once the bar is loaded, and
 * one minute after an attempt to declare the next one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->timestamp('horloge_fin')->nullable()->after('essai_en_cours_id');
        });

        Schema::table('essais', function (Blueprint $table) {
            $table->timestamp('annonce_avant')->nullable()->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('horloge_fin');
        });

        Schema::table('essais', function (Blueprint $table) {
            $table->dropColumn('annonce_avant');
        });
    }
};
