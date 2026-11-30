<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPF weigh-in: lot number, squat rack settings (the existing rack and
 * safety columns are the bench press ones) and the attempts table, which
 * receives the first attempt of each lift declared at the weigh-in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            // Lot drawn at random: orders athletes lifting the same weight.
            $table->unsignedSmallInteger('numero_tirage')->nullable()->after('reference_inscription');
            $table->string('hauteur_rack_squat', 10)->nullable()->after('hauteur_securites');
            $table->string('hauteur_securites_squat', 10)->nullable()->after('hauteur_rack_squat');
            $table->unique(['competition_id', 'numero_tirage']);
        });

        Schema::create('essais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            // squat, bench or deadlift; attempt 1 to 3.
            $table->string('mouvement', 10);
            $table->unsignedTinyInteger('numero');
            $table->decimal('charge', 5, 2)->nullable();
            // Changes of the declared weight (limited by the IPF rules).
            $table->unsignedTinyInteger('changements')->default(0);
            // a_venir, en_cours, valide, refuse, non_tente
            $table->string('statut', 12)->default('a_venir');
            $table->timestamps();
            $table->unique(['athlete_id', 'mouvement', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('essais');

        Schema::table('athletes', function (Blueprint $table) {
            $table->dropUnique(['competition_id', 'numero_tirage']);
            $table->dropColumn(['numero_tirage', 'hauteur_rack_squat', 'hauteur_securites_squat']);
        });
    }
};
