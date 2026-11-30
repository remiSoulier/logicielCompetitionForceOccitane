<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single-use access codes: the régie and the referees connect to one
 * competition with a short code (or its QR code), without an account. A
 * code is used once; the device then stays connected to that competition,
 * with that role, until the competition is closed or the admin disconnects
 * it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codes_acces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 12)->unique();
            // regie or arbitre (then poste: gauche, centre, droit)
            $table->string('role', 10);
            $table->string('poste', 8)->nullable();
            $table->timestamp('utilise_le')->nullable();
            $table->timestamp('vu_le')->nullable();
            $table->timestamp('revoque_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codes_acces');
    }
};
