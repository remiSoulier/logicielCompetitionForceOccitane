<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Hors match », ticked at the weigh-in (nationality, weigh-in, other): the
 * athlete lifts but is not ranked and cannot beat a record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->boolean('hors_match')->default(false)->after('equipement');
            $table->string('hors_match_motif', 20)->nullable()->after('hors_match');
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn(['hors_match', 'hors_match_motif']);
        });
    }
};
