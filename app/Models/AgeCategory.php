<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgeCategory extends Model
{
    /** @use HasFactory<\Database\Factories\AgeCategoryFactory> */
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

    public function competitionCategories(): HasMany
    {
        return $this->hasMany(CompetitionCategory::class);
    }
}
