<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platforms: a competition runs on one or more platforms in parallel, each
 * with its passage groups and its own passage state (attempt or athlete on
 * the platform, attempt clock, break). Every competition gets « Plateau 1 »,
 * which takes over the state kept until now on the competition.
 */
return new class extends Migration
{
    private const STATE = ['athlete_en_cours_id', 'essai_en_cours_id', 'horloge_fin', 'pause_fin', 'pause_restant', 'pause_message'];

    public function up(): void
    {
        Schema::create('plateaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 60);
            $table->unsignedTinyInteger('ordre')->default(1);
            $table->foreignId('athlete_en_cours_id')->nullable()->constrained('athletes')->nullOnDelete();
            $table->foreignId('essai_en_cours_id')->nullable()->constrained('essais')->nullOnDelete();
            $table->timestamp('horloge_fin')->nullable();
            $table->timestamp('pause_fin')->nullable();
            $table->unsignedInteger('pause_restant')->nullable();
            $table->string('pause_message', 120)->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('competitions')->orderBy('id')->get(['id', ...self::STATE])->each(fn ($c) => DB::table('plateaux')->insert([
            'competition_id' => $c->id, 'nom' => 'Plateau 1', 'ordre' => 1,
            'athlete_en_cours_id' => $c->athlete_en_cours_id, 'essai_en_cours_id' => $c->essai_en_cours_id,
            'horloge_fin' => $c->horloge_fin, 'pause_fin' => $c->pause_fin, 'pause_restant' => $c->pause_restant, 'pause_message' => $c->pause_message,
            'created_at' => $now, 'updated_at' => $now,
        ]));

        Schema::table('passage_groups', function (Blueprint $table) {
            $table->foreignId('plateau_id')->nullable()->after('competition_id')->constrained('plateaux')->nullOnDelete();
        });
        DB::table('plateaux')->get(['id', 'competition_id'])
            ->each(fn ($p) => DB::table('passage_groups')->where('competition_id', $p->competition_id)->update(['plateau_id' => $p->id]));

        Schema::table('competitions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('athlete_en_cours_id');
            $table->dropConstrainedForeignId('essai_en_cours_id');
            $table->dropColumn(['horloge_fin', 'pause_fin', 'pause_restant', 'pause_message']);
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->foreignId('athlete_en_cours_id')->nullable()->after('statut')->constrained('athletes')->nullOnDelete();
            $table->foreignId('essai_en_cours_id')->nullable()->after('athlete_en_cours_id')->constrained('essais')->nullOnDelete();
            $table->timestamp('horloge_fin')->nullable()->after('essai_en_cours_id');
            $table->timestamp('pause_fin')->nullable()->after('horloge_fin');
            $table->unsignedInteger('pause_restant')->nullable()->after('pause_fin');
            $table->string('pause_message', 120)->nullable()->after('pause_restant');
        });

        // The state of the first platform goes back to the competition.
        DB::table('plateaux')->orderByDesc('ordre')->orderByDesc('id')->get()
            ->each(fn ($p) => DB::table('competitions')->where('id', $p->competition_id)->update(collect((array) $p)->only(self::STATE)->all()));

        Schema::table('passage_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plateau_id');
        });
        Schema::dropIfExists('plateaux');
    }
};
