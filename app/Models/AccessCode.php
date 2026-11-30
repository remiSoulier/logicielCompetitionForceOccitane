<?php

namespace App\Models;

use App\Services\RefereeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single-use access code to one competition: the régie, or a referee at
 * a given position.
 */
class AccessCode extends Model
{
    protected $table = 'codes_acces';

    public const ROLE_REGIE = 'regie';

    public const ROLE_ARBITRE = 'arbitre';

    protected $fillable = [
        'competition_id',
        'user_id',
        'code',
        'role',
        'poste',
        'utilise_le',
        'vu_le',
        'revoque_le',
    ];

    protected function casts(): array
    {
        return [
            'utilise_le' => 'datetime',
            'vu_le' => 'datetime',
            'revoque_le' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    /** « K7Q-4MZ » : easier to read out and type. */
    public function formatted(): string
    {
        return substr($this->code, 0, 3).'-'.substr($this->code, 3);
    }

    public function label(): string
    {
        return $this->role === self::ROLE_REGIE
            ? 'Régie'
            : (RefereeService::POST_LABELS[$this->poste] ?? 'Arbitre');
    }

    /** Still gives access: not disconnected, competition not closed. */
    public function isActive(): bool
    {
        return $this->revoque_le === null && ! $this->competition->isTerminee();
    }

    public function isUsed(): bool
    {
        return $this->utilise_le !== null;
    }
}
