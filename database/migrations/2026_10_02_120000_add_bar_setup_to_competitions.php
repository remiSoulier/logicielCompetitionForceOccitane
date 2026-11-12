<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empty bar and collar weights, so the loaders' screen can tell which plates
 * to put on each side for a given charge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->decimal('poids_barre', 5, 2)->default(20)->after('lieu');
            // Weight of ONE collar (there is one on each side).
            $table->decimal('poids_collier', 4, 2)->default(2.5)->after('poids_barre');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn(['poids_barre', 'poids_collier']);
        });
    }
};
