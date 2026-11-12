<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference of the online registration the athlete was imported from: a new
 * import of the same file updates the athlete instead of duplicating it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->string('reference_inscription', 64)->nullable()->after('competition_id');
            $table->unique(['competition_id', 'reference_inscription']);
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropUnique(['competition_id', 'reference_inscription']);
            $table->dropColumn('reference_inscription');
        });
    }
};
