<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records of an organiser (regional, national, international) by sex,
 * weight and age category and lift (squat, bench, deadlift, total), and
 * the records beaten during a competition, waiting for the organiser's
 * validation before the table changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Level of the competition: records up to this level are official
        // there; a higher one is shown « non officiel » (a French record in a
        // regional competition).
        Schema::table('competitions', function (Blueprint $table) {
            $table->string('niveau_records', 15)->default('regional')->after('nombre_arbitres');
        });

        Schema::create('records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // regional, national, international
            $table->string('niveau', 15);
            $table->char('sexe', 1);
            // Names as in the competitions: « -93 kg », « Senior » (« Open » = every age).
            $table->string('categorie_poids', 20);
            $table->string('categorie_age', 30);
            // squat, bench, deadlift, total
            $table->string('mouvement', 10);
            $table->decimal('charge', 6, 2);
            $table->string('detenteur')->nullable();
            $table->string('club')->nullable();
            $table->date('date')->nullable();
            $table->string('lieu')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'niveau', 'sexe', 'categorie_poids', 'categorie_age', 'mouvement'], 'records_unique');
        });

        Schema::create('records_battus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('records')->cascadeOnDelete();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            // The attempt that beat it (for the total: the last good attempt).
            $table->foreignId('essai_id')->nullable()->constrained('essais')->nullOnDelete();
            $table->decimal('ancienne_charge', 6, 2);
            $table->decimal('nouvelle_charge', 6, 2);
            // False: a record above the competition's level (not homologable),
            // shown for information, never proposed for validation.
            $table->boolean('officiel')->default(true);
            // a_valider, valide, rejete
            $table->string('statut', 10)->default('a_valider');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('records_battus');
        Schema::dropIfExists('records');

        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('niveau_records');
        });
    }
};
