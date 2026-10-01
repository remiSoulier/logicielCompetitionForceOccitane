<?php

namespace App\Models;

use Database\Factories\AgeCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgeCategory extends Model
{
    /** @use HasFactory<AgeCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'nom',
        'age_min',
        'age_max',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'age_min' => 'integer',
            'age_max' => 'integer',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    /**
     * Badge colours, one per age category in their display order
     * (Junior blue, Senior green, Master violet…), cycling when there are
     * more categories.
     */
    private const BADGE_CLASSES = [
        'bg-sky-100 text-sky-800 ring-sky-300',
        'bg-emerald-100 text-emerald-800 ring-emerald-300',
        'bg-violet-100 text-violet-800 ring-violet-300',
        'bg-amber-100 text-amber-800 ring-amber-300',
        'bg-orange-100 text-orange-800 ring-orange-300',
        'bg-stone-200 text-stone-800 ring-stone-400',
        'bg-cyan-100 text-cyan-800 ring-cyan-300',
        'bg-fuchsia-100 text-fuchsia-800 ring-fuchsia-300',
    ];

    public function badgeClasses(): string
    {
        return self::BADGE_CLASSES[$this->ordre % count(self::BADGE_CLASSES)];
    }
}
