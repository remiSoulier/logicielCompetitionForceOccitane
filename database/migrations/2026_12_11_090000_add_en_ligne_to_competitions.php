<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One online ranking page per competition: the organiser chooses which
 * competitions are published (« Publier en ligne »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->boolean('en_ligne')->default(false)->after('statut');
        });

        // Until now the competition in progress was published automatically.
        DB::table('competitions')->where('statut', 'en_cours')->update(['en_ligne' => true]);
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('en_ligne');
        });
    }
};
