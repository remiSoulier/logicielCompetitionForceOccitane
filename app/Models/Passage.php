<?php

namespace App\Models;

use Database\Factories\PassageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Passage extends Model
{
    /** @use HasFactory<PassageFactory> */
    use HasFactory;

    protected $fillable = [
        'athlete_id',
        'repetitions',
        'statut',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'repetitions' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function repetitionEvents(): HasMany
    {
        return $this->hasMany(RepetitionEvent::class);
    }

    public function isEnCours(): bool
    {
        return $this->statut === 'en_cours';
    }

    public function isTermine(): bool
    {
        return $this->statut === 'termine';
    }
}
