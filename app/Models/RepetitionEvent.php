<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepetitionEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'passage_id',
        'user_id',
        'type',
        'ancienne_valeur',
        'nouvelle_valeur',
    ];

    protected function casts(): array
    {
        return [
            'ancienne_valeur' => 'integer',
            'nouvelle_valeur' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
