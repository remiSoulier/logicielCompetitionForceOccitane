<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bench settings given by the athlete at the weigh-in, shown to the loaders
 * and spotters: height of the rack uprights and of the safety arms. Free
 * text ("12", "8+", "4 bas") since benches number their holes differently.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('hauteur_rack', 10)->nullable()->after('poids');
            $table->string('hauteur_securites', 10)->nullable()->after('hauteur_rack');
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn(['hauteur_rack', 'hauteur_securites']);
        });
    }
};
