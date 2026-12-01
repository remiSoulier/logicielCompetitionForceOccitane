<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A weight category may be reserved to the young: IPF -53 kg (men) and
 * -43 kg (women) are for Sub-juniors and Juniors only (up to 23 years in
 * the calendar year).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weight_categories', function (Blueprint $table) {
            $table->unsignedTinyInteger('age_max')->nullable()->after('poids_max');
        });
    }

    public function down(): void
    {
        Schema::table('weight_categories', function (Blueprint $table) {
            $table->dropColumn('age_max');
        });
    }
};
