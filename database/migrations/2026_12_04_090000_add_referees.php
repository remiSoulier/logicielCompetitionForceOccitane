<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referees on tablets: 1, 2 or 3 referees per competition, a secret link
 * (QR code) to open the referee page without an account, and one decision
 * per referee and attempt, with the IPF cards of a red light.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->unsignedTinyInteger('nombre_arbitres')->default(3)->after('mouvement_libelle');
            $table->string('jeton_arbitres', 40)->nullable()->after('nombre_arbitres');
        });

        Schema::table('essais', function (Blueprint $table) {
            // « arbitres » (tablets) or « table » (entered by the régie).
            $table->string('decide_par', 10)->nullable()->after('decide_le');
        });

        Schema::create('decisions_arbitre', function (Blueprint $table) {
            $table->id();
            $table->foreignId('essai_id')->constrained('essais')->cascadeOnDelete();
            // gauche, centre or droit
            $table->string('poste', 8);
            $table->boolean('blanche');
            // Red light: the IPF cards given (rouge, bleu, jaune).
            $table->json('cartons')->nullable();
            $table->timestamps();
            $table->unique(['essai_id', 'poste']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decisions_arbitre');

        Schema::table('essais', function (Blueprint $table) {
            $table->dropColumn('decide_par');
        });

        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn(['nombre_arbitres', 'jeton_arbitres']);
        });
    }
};
