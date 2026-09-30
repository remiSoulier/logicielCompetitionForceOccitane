<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionCategory extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'weight_category_id',
        'age_category_id',
        'charge',
        'nom',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'charge' => 'decimal:2',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function weightCategory(): BelongsTo
    {
        return $this->belongsTo(WeightCategory::class);
    }

    public function ageCategory(): BelongsTo
    {
        return $this->belongsTo(AgeCategory::class);
    }

    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    public function label(): string
    {
        if ($this->nom) {
            return $this->nom;
        }

        return sprintf(
            '%s — %s — %s kg',
            $this->ageCategory?->nom,
            $this->weightCategory?->displayName(),
            $this->chargeFormatted()
        );
    }

    /**
     * The charge without trailing zeros (e.g. "100" instead of "100.00",
     * "102.5" instead of "102.50").
     */
    public function chargeFormatted(): ?string
    {
        if ($this->charge === null) {
            return null;
        }

        return rtrim(rtrim((string) $this->charge, '0'), '.');
    }
}
