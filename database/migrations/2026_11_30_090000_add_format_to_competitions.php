<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Competition format: « max_reps » (repetitions at a fixed charge on one
 * movement, the original Force Occitane challenge), « force_3 » (IPF
 * powerlifting) or « force_bench » (IPF bench only). Existing competitions
 * are max reps on the bench press.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->string('format', 20)->default('max_reps')->after('lieu');
            // Max reps only: squat, bench, deadlift or libre (named below).
            $table->string('mouvement', 20)->default('bench')->after('format');
            $table->string('mouvement_libelle', 60)->nullable()->after('mouvement');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn(['format', 'mouvement', 'mouvement_libelle']);
        });
    }
};
