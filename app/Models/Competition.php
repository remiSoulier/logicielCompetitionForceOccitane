<?php

namespace App\Models;

use Database\Factories\CompetitionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Competition extends Model
{
    /** @use HasFactory<CompetitionFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'nom',
        'date',
        'lieu',
        'format',
        'mouvement',
        'mouvement_libelle',
        'nombre_arbitres',
        'jeton_arbitres',
        'niveau_records',
        'poids_barre',
        'poids_collier',
        'statut',
        'en_ligne',
        'athlete_en_cours_id',
        'essai_en_cours_id',
        'horloge_fin',
        'pause_fin',
        'pause_restant',
        'pause_message',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'en_ligne' => 'boolean',
            'pause_fin' => 'datetime',
            'horloge_fin' => 'datetime',
            'nombre_arbitres' => 'integer',
            'pause_restant' => 'integer',
            'poids_barre' => 'decimal:2',
            'poids_collier' => 'decimal:2',
        ];
    }

    /** Letters and digits of a public code, without the ones easy to mix up (0/o, 1/l/i). */
    private const PUBLIC_CODE_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Every new competition gets its public code. Done at insertion rather
     * than in a « creating » listener, which faked events would skip.
     */
    protected function performInsert(Builder $query)
    {
        $this->code_public ??= self::newPublicCode();

        return parent::performInsert($query);
    }

    /** A free public code: 6 characters, not guessable. */
    public static function newPublicCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::PUBLIC_CODE_ALPHABET[random_int(0, strlen(self::PUBLIC_CODE_ALPHABET) - 1)];
            }
        } while (DB::table('competitions')->where('code_public', $code)->exists());

        return $code;
    }

    /**
     * Address of one of the competition's public screens or APIs (routes
     * « c.* »): /c/{code}/live, /c/{code}/api/ipf…
     */
    public function publicRoute(string $name, array $parameters = []): string
    {
        return route("c.{$name}", ['competitionPublique' => $this->code_public] + $parameters);
    }

    /**
     * Address of the competition's page on the online ranking site
     * (…/c/{code}), or null when no site is configured.
     */
    public function onlineUrl(): ?string
    {
        $api = config('services.classement_en_ligne.url');

        return $api ? self::onlineSite($api).'c/'.$this->code_public : null;
    }

    /** Home of the online ranking site, from its API address. */
    public static function onlineSite(string $api): string
    {
        return preg_replace('#/api/classement/?$#', '', rtrim($api, '/')).'/';
    }

    /** Formats: key => label. */
    public const FORMATS = [
        'max_reps' => 'Max reps',
        'force_3' => 'Force athlétique IPF (3 mouvements)',
        'force_bench' => 'Bench only IPF',
    ];

    /** Formats that can be chosen. */
    public const AVAILABLE_FORMATS = ['max_reps', 'force_3', 'force_bench'];

    /** Formats that can be started (all of them since the IPF régie). */
    public const RUNNABLE_FORMATS = ['max_reps', 'force_3', 'force_bench'];

    /** The three powerlifting movements, in competition order. */
    public const LIFTS = [
        'squat' => 'Squat',
        'bench' => 'Développé couché',
        'deadlift' => 'Soulevé de terre',
    ];

    /** Short names, for table headers and screens. */
    public const LIFT_SHORT = [
        'squat' => 'squat',
        'bench' => 'bench',
        'deadlift' => 'terre',
    ];

    /** Referee positions by number of referees. */
    public const REFEREE_POSTS = [
        1 => ['centre'],
        2 => ['gauche', 'droit'],
        3 => ['gauche', 'centre', 'droit'],
    ];

    /** Movements of a max reps competition: key => label. */
    public const MOUVEMENTS = [
        'squat' => 'Squat',
        'bench' => 'Développé couché',
        'deadlift' => 'Soulevé de terre',
        'libre' => 'Mouvement libre',
    ];

    public function isMaxReps(): bool
    {
        return ($this->format ?? 'max_reps') === 'max_reps';
    }

    /** IPF powerlifting or bench only: attempts judged by referees. */
    public function isIpf(): bool
    {
        return in_array($this->format, ['force_3', 'force_bench'], true);
    }

    public function isRunnable(): bool
    {
        return in_array($this->format ?? 'max_reps', self::RUNNABLE_FORMATS, true);
    }

    /**
     * Movements contested, in competition order: the three lifts, the bench
     * press alone, or the max reps movement.
     *
     * @return list<string>
     */
    public function lifts(): array
    {
        return match ($this->format) {
            'force_3' => array_keys(self::LIFTS),
            'force_bench' => ['bench'],
            default => [$this->mouvement ?? 'bench'],
        };
    }

    /** @return list<string> */
    public function refereePosts(): array
    {
        return self::REFEREE_POSTS[$this->nombre_arbitres ?? 3] ?? self::REFEREE_POSTS[3];
    }

    /** Secret of the referees' link (QR code), created when first needed. */
    public function refereeToken(): string
    {
        if (! $this->jeton_arbitres) {
            $this->update(['jeton_arbitres' => Str::random(32)]);
        }

        return $this->jeton_arbitres;
    }

    public function formatLabel(): string
    {
        return self::FORMATS[$this->format ?? 'max_reps'] ?? $this->format;
    }

    /** « Développé couché », « Squat »… or the name typed for a free movement. */
    public function mouvementLabel(): string
    {
        if ($this->isIpf()) {
            return implode(', ', array_map(fn (string $lift) => self::LIFTS[$lift], $this->lifts()));
        }

        $mouvement = $this->mouvement ?? 'bench';

        if ($mouvement === 'libre') {
            return filled($this->mouvement_libelle) ? $this->mouvement_libelle : self::MOUVEMENTS['libre'];
        }

        return self::MOUVEMENTS[$mouvement] ?? $mouvement;
    }

    /**
     * Rack and safety heights asked at the weigh-in and shown to the loaders:
     * squat and bench press only.
     */
    public function usesRack(): bool
    {
        return array_intersect($this->lifts(), ['squat', 'bench']) !== [];
    }

    /** A bar is chosen at registration in max reps only. */
    public function usesBars(): bool
    {
        return $this->isMaxReps();
    }

    /**
     * The general ranking converts a result into IPF GL bench points: it only
     * makes sense for a max reps on the bench press.
     */
    public function hasGeneralRanking(): bool
    {
        return $this->isMaxReps() && ($this->mouvement ?? 'bench') === 'bench';
    }

    /** « Sur le banc » / « Sur le plateau », for the loaders and screens. */
    public function enPlaceLabel(): string
    {
        return ($this->mouvement ?? 'bench') === 'bench' ? 'Sur le banc' : 'Sur le plateau';
    }

    /** The admin who created the competition and manages it. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * An admin manages their own competitions. A competition without an owner
     * (demo or test data) can be opened by any admin.
     */
    public function isManagedBy(?User $user): bool
    {
        return $user !== null && $user->isAdmin() && ($this->user_id === null || $this->user_id === $user->id);
    }

    /** Competitions an admin can see in their list. */
    public function scopeManagedBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
    }

    public function weightCategories(): HasMany
    {
        return $this->hasMany(WeightCategory::class);
    }

    public function ageCategories(): HasMany
    {
        return $this->hasMany(AgeCategory::class);
    }

    public function bars(): HasMany
    {
        return $this->hasMany(Bar::class);
    }

    public function passageGroups(): HasMany
    {
        return $this->hasMany(PassageGroup::class);
    }

    public function athletes(): HasMany
    {
        // Athletes loaded from here know their competition without a query
        // (their ranking category depends on the format).
        return $this->hasMany(Athlete::class)->chaperone();
    }

    /** IPF: the attempt on the platform. */
    public function essaiEnCours(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'essai_en_cours_id');
    }

    public function athleteEnCours(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_en_cours_id');
    }

    public function isEnPreparation(): bool
    {
        return $this->statut === 'preparation';
    }

    public function isEnCours(): bool
    {
        return $this->statut === 'en_cours';
    }

    public function isTerminee(): bool
    {
        return $this->statut === 'terminee';
    }

    /**
     * Break between groups: "aucune", "en_cours" (counting down), "suspendue"
     * (countdown stopped by the operator) or "depassee" (time is up, the
     * next passage has not started yet).
     */
    public function pauseState(): array
    {
        $remaining = match (true) {
            $this->pause_fin !== null => max(0, (int) ceil(now()->diffInMilliseconds($this->pause_fin, false) / 1000)),
            $this->pause_restant !== null => $this->pause_restant,
            default => null,
        };

        return [
            'statut' => match (true) {
                $this->pause_fin !== null => $remaining > 0 ? 'en_cours' : 'depassee',
                $this->pause_restant !== null => 'suspendue',
                default => 'aucune',
            },
            'fin' => $this->pause_fin?->toIso8601ZuluString('millisecond'),
            'restant' => $remaining,
            'message' => $this->pause_message,
        ];
    }

    public function hasPause(): bool
    {
        return $this->pause_fin !== null || $this->pause_restant !== null;
    }
}
