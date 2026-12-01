<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the age of the categories is counted: reached in the calendar year
 * (IPF / FFForce, the default) or on the day of the competition (WRPF).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->boolean('age_au_jour')->default(false)->after('niveau_records');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('age_au_jour');
        });
    }
};
