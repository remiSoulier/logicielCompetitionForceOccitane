<?php

namespace App\Models;

use Database\Factories\BarFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A charge offered to one sex for a competition. Athletes pick one of the
 * bars of their sex at registration, independently of their category.
 */
class Bar extends Model
{
    /** @use HasFactory<BarFactory> */
    use HasFactory;

    protected $fillable = [
        'competition_id',
        'sexe',
        'charge',
        'ordre',
    ];

    protected function casts(): array
    {
        return [
            'charge' => 'decimal:2',
        ];
    }

    /**
     * Women first (as on the competition poster), then by charge. Written
     * explicitly because MySQL sorts an enum column by declaration order
     * while SQLite sorts it as text.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw("CASE WHEN sexe = 'F' THEN 0 ELSE 1 END")->orderBy('charge');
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
     * Athletes who have already competed (or are competing) on this bar:
     * their result was achieved with this charge, so it must not change.
     */
    public function competedAthletes(): HasMany
    {
        return $this->athletes()->whereIn('statut', ['en_cours', 'termine']);
    }

    public function sexeLabel(): string
    {
        return $this->sexe === 'F' ? 'Femmes' : 'Hommes';
    }

    /**
     * The charge without trailing zeros (e.g. "100" instead of "100.00",
     * "102.5" instead of "102.50").
     */
    public function chargeFormatted(): string
    {
        return rtrim(rtrim((string) $this->charge, '0'), '.');
    }

    public function label(): string
    {
        return "{$this->sexeLabel()} — {$this->chargeFormatted()} kg";
    }
}
