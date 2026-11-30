<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPF attempt engine: the attempt on the platform, decision time and jury
 * corrections, and passage groups (flights) by weight × age category
 * without a bar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->foreignId('essai_en_cours_id')->nullable()->after('athlete_en_cours_id')
                ->constrained('essais')->nullOnDelete();
        });

        Schema::table('essais', function (Blueprint $table) {
            $table->timestamp('decide_le')->nullable()->after('statut');
            // Decision changed by the jury after it was given.
            $table->boolean('corrige')->default(false)->after('decide_le');
        });

        // IPF categories have no bar: weight × age only.
        Schema::table('passage_group_categories', function (Blueprint $table) {
            $table->foreignId('bar_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('essai_en_cours_id');
        });

        Schema::table('essais', function (Blueprint $table) {
            $table->dropColumn(['decide_le', 'corrige']);
        });
    }
};
