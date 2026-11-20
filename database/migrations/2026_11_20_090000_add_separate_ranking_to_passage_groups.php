<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A group can have its own general ranking (« Prime Time »): its athletes are
 * ranked together, all categories and sexes mixed, and left out of the
 * women's and men's general rankings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passage_groups', function (Blueprint $table) {
            $table->boolean('classement_separe')->default(false)->after('ordre');
        });

        // Existing « Prime Time » groups get it straight away.
        DB::table('passage_groups')->whereRaw("LOWER(REPLACE(nom, ' ', '')) LIKE '%primetime%'")->update(['classement_separe' => true]);
    }

    public function down(): void
    {
        Schema::table('passage_groups', function (Blueprint $table) {
            $table->dropColumn('classement_separe');
        });
    }
};
