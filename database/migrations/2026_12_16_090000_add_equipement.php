<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPF divisions: classic (raw) or equipped, per athlete; records are kept
 * per division too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('equipement', 10)->default('classique')->after('sexe');
        });

        Schema::table('records', function (Blueprint $table) {
            $table->string('equipement', 10)->default('classique')->after('sexe');
            // The new index first: MySQL keeps the user_id foreign key on it.
            $table->unique(['user_id', 'niveau', 'sexe', 'equipement', 'categorie_poids', 'categorie_age', 'mouvement'], 'records_unique_division');
            $table->dropUnique('records_unique');
        });
    }

    public function down(): void
    {
        Schema::table('records', function (Blueprint $table) {
            $table->unique(['user_id', 'niveau', 'sexe', 'categorie_poids', 'categorie_age', 'mouvement'], 'records_unique');
            $table->dropUnique('records_unique_division');
            $table->dropColumn('equipement');
        });

        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn('equipement');
        });
    }
};
