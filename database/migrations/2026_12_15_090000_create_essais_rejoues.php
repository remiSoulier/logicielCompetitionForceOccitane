<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPF attempt to redo (wrongly loaded bar, spotter or loader error,
 * equipment, announcement, refereeing error): the attempt is taken again,
 * at the end of the round or at once (« suite »). The cancelled result is
 * kept in essais_rejoues.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('essais', function (Blueprint $table) {
            // While the attempt waits to be redone: « fin » (end of the round) or « suite » (at once).
            $table->string('rejoue', 5)->nullable()->after('corrige');
            $table->unsignedTinyInteger('refait')->default(0)->after('rejoue');
        });

        Schema::create('essais_rejoues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('essai_id')->constrained('essais')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('ancienne_charge', 6, 2)->nullable();
            $table->string('ancien_statut', 10);
            $table->decimal('nouvelle_charge', 6, 2);
            $table->string('motif', 20);
            $table->string('placement', 5);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('essais_rejoues');
        Schema::table('essais', function (Blueprint $table) {
            $table->dropColumn(['rejoue', 'refait']);
        });
    }
};
