<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The light (and cards) given by one referee to one attempt.
 */
class RefereeDecision extends Model
{
    protected $table = 'decisions_arbitre';

    protected $fillable = [
        'essai_id',
        'poste',
        'blanche',
        'cartons',
    ];

    protected function casts(): array
    {
        return [
            'blanche' => 'boolean',
            'cartons' => 'array',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'essai_id');
    }
}
