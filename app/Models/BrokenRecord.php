<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record beaten during a competition, waiting for the organiser's
 * validation (then the record table changes) or rejection.
 */
class BrokenRecord extends Model
{
    protected $table = 'records_battus';

    protected $fillable = ['record_id', 'competition_id', 'athlete_id', 'essai_id', 'ancienne_charge', 'nouvelle_charge', 'officiel', 'statut'];

    protected function casts(): array
    {
        return ['ancienne_charge' => 'decimal:2', 'nouvelle_charge' => 'decimal:2', 'officiel' => 'boolean'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'essai_id');
    }
}
