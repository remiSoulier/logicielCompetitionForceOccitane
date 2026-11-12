<?php

use App\Models\Athlete;
use App\Services\CategoryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remember which categories the admin chose by hand: recalculating the
 * categories after a change of bounds must never overwrite them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->boolean('weight_category_manual')->default(false)->after('weight_category_id');
            $table->boolean('age_category_manual')->default(false)->after('age_category_id');
        });

        // Existing athletes: a category that differs from what bodyweight and
        // birth date give today was set by hand.
        $service = app(CategoryService::class);

        Athlete::with('competition')->get()->each(function (Athlete $athlete) use ($service) {
            $detected = $service->detectFor($athlete);

            $athlete->forceFill([
                'weight_category_manual' => $athlete->weight_category_id !== null
                    && $athlete->weight_category_id !== $detected['weight_category']?->id,
                'age_category_manual' => $athlete->age_category_id !== null
                    && $athlete->age_category_id !== $detected['age_category']?->id,
            ])->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn(['weight_category_manual', 'age_category_manual']);
        });
    }
};
