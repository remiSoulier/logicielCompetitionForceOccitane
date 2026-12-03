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

    /** IPF: the match sheet (next attempts declared at the table) only. */
    public const ROLE_FEUILLE = 'feuille';

    /** IPF: the platform (bar loaded, clock, decision, round order) only. */
    public const ROLE_PASSAGE = 'passage';

    /** IPF: the jury (corrections and attempts to redo). */
    public const ROLE_JURY = 'jury';

    /** Codes of the table: the whole régie, or one of its two halves. */
    public const TABLE_ROLES = [self::ROLE_REGIE, self::ROLE_FEUILLE, self::ROLE_PASSAGE];

    /** Every code that is not a referee's. */
    public const STAFF_ROLES = [...self::TABLE_ROLES, self::ROLE_JURY];

    public const ROLE_LABELS = [
        self::ROLE_REGIE => 'Régie',
        self::ROLE_FEUILLE => 'Feuille de match',
        self::ROLE_PASSAGE => 'Régie passage',
        self::ROLE_JURY => 'Jury',
    ];

    protected $fillable = [
        'competition_id',
        'plateau_id',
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

    /** The platform it opens (none: the first one). */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class, 'plateau_id');
    }

    /** « K7Q-4MZ » : easier to read out and type. */
    public function formatted(): string
    {
        return substr($this->code, 0, 3).'-'.substr($this->code, 3);
    }

    public function label(): string
    {
        return self::ROLE_LABELS[$this->role] ?? (RefereeService::POST_LABELS[$this->poste] ?? 'Arbitre');
    }

    public function isStaff(): bool
    {
        return in_array($this->role, self::STAFF_ROLES, true);
    }

    /** The page this code opens. */
    public function homeRoute(): string
    {
        return match ($this->role) {
            self::ROLE_FEUILLE => 'regie.feuille',
            self::ROLE_PASSAGE => 'regie.passage',
            self::ROLE_JURY => 'jury',
            self::ROLE_ARBITRE => 'arbitre',
            default => 'regie.index',
        };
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
