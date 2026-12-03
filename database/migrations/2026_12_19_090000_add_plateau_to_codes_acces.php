<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An access code opens one platform: the régie, the match sheet, the
 * platform régie, the jury or a referee position of that platform (none:
 * the first platform).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codes_acces', function (Blueprint $table) {
            $table->foreignId('plateau_id')->nullable()->after('competition_id')->constrained('plateaux')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('codes_acces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plateau_id');
        });
    }
};
