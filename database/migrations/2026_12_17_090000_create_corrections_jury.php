<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The jury's history: decisions corrected (corrections_jury) and attempts
 * granted again (essais_rejoues), with who decided: an organiser account or
 * a « Jury » access code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('corrections_jury', function (Blueprint $table) {
            $table->id();
            $table->foreignId('essai_id')->constrained('essais')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('code_acces_id')->nullable()->constrained('codes_acces')->nullOnDelete();
            $table->string('ancien_statut', 10);
            $table->string('nouveau_statut', 10);
            $table->timestamps();
        });

        Schema::table('essais_rejoues', function (Blueprint $table) {
            $table->foreignId('code_acces_id')->nullable()->after('user_id')->constrained('codes_acces')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('essais_rejoues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('code_acces_id');
        });
        Schema::dropIfExists('corrections_jury');
    }
};
