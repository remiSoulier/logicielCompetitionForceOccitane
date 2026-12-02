<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A passage group (flight). Its athletes are those of the ranking
 * categories assigned to it, plus athletes assigned to it individually.
 */
class PassageGroup extends Model
{
    protected $fillable = [
        'competition_id',
        'plateau_id',
        'nom',
        'ordre',
        'classement_separe',
    ];

    protected function casts(): array
    {
        return ['classement_separe' => 'boolean'];
    }

    /** The platform the group lifts on (the first one when none). */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class, 'plateau_id');
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(PassageGroupCategory::class);
    }

    /**
     * Athletes assigned to this group individually (not through a category).
     */
    public function individualAthletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }
}
