<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A decision corrected by the jury: the result before and after. */
class JuryCorrection extends Model
{
    protected $table = 'corrections_jury';

    protected $fillable = ['essai_id', 'user_id', 'code_acces_id', 'ancien_statut', 'nouveau_statut'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'essai_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
