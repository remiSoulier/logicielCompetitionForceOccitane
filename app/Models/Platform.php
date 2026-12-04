<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platform of a competition: its passage groups, and what is happening on
 * it (the attempt or athlete on the platform, the attempt clock, the break
 * between groups). A competition always has at least « Plateau 1 ».
 */
class Platform extends Model
{
    protected $table = 'plateaux';

    protected $fillable = [
        'competition_id', 'nom', 'ordre',
        'athlete_en_cours_id', 'essai_en_cours_id', 'horloge_fin',
        'pause_fin', 'pause_restant', 'pause_message',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'horloge_fin' => 'datetime',
            'pause_fin' => 'datetime',
            'pause_restant' => 'integer',
        ];
    }

    /** The first platform (« Plateau 1 ») keeps the competition's screen addresses. */
    public function isFirst(): bool
    {
        return $this->competition->platform()->id === $this->id;
    }

    /**
     * Address of one of this platform's public screens or APIs:
     * /c/{code}/live… for the first platform, /c/{code}/p/{n}/live… for the others.
     */
    public function publicRoute(string $name, array $parameters = []): string
    {
        return $this->isFirst()
            ? $this->competition->publicRoute($name, $parameters)
            : route("c.p.{$name}", ['competitionPublique' => $this->competition->code_public, 'numero' => $this->ordre] + $parameters);
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function passageGroups(): HasMany
    {
        return $this->hasMany(PassageGroup::class, 'plateau_id');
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
