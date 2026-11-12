<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Break between two groups: a countdown shown on the screens.
 * Running: pause_fin is set. Stopped: pause_restant (seconds) is set.
 * No break: both are null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->timestamp('pause_fin')->nullable()->after('athlete_en_cours_id');
            $table->unsignedInteger('pause_restant')->nullable()->after('pause_fin');
            $table->string('pause_message', 120)->nullable()->after('pause_restant');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn(['pause_fin', 'pause_restant', 'pause_message']);
        });
    }
};
