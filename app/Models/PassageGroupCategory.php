<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Assignment of a ranking category (bar × weight × age, or weight × age in
 * IPF) to a passage group.
 */
class PassageGroupCategory extends Model
{
    protected $fillable = [
        'passage_group_id',
        'bar_id',
        'weight_category_id',
        'age_category_id',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(PassageGroup::class, 'passage_group_id');
    }

    public function bar(): BelongsTo
    {
        return $this->belongsTo(Bar::class);
    }

    public function weightCategory(): BelongsTo
    {
        return $this->belongsTo(WeightCategory::class);
    }

    public function ageCategory(): BelongsTo
    {
        return $this->belongsTo(AgeCategory::class);
    }

    public function key(): string
    {
        return self::makeKey($this->bar_id, $this->weight_category_id, $this->age_category_id);
    }

    /** Category key; no bar (IPF) gives « 0 ». */
    public static function makeKey(?int $barId, int $weightCategoryId, int $ageCategoryId): string
    {
        return ($barId ?? 0)."-{$weightCategoryId}-{$ageCategoryId}";
    }

    /**
     * "Senior — Femmes -63 kg · 50 kg", without the bar in IPF.
     */
    public function label(): string
    {
        $label = "{$this->ageCategory?->nom} — {$this->weightCategory?->displayName()}";

        return $this->bar ? "{$label} · {$this->bar->chargeFormatted()} kg" : $label;
    }
}
