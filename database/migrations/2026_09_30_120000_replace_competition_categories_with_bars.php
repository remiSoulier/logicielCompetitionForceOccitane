<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The charge no longer depends on the weight/age category: each competition
 * offers a list of bars per sex, and every athlete picks one of them at
 * registration. Weight and age categories are now stored on the athlete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->enum('sexe', ['M', 'F']);
            $table->decimal('charge', 6, 2);
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(['competition_id', 'sexe', 'charge']);
        });

        Schema::table('athletes', function (Blueprint $table) {
            $table->foreignId('weight_category_id')->nullable()->after('competition_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('age_category_id')->nullable()->after('weight_category_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('bar_id')->nullable()->after('age_category_id')
                ->constrained()->nullOnDelete();
        });

        $this->migrateExistingData();

        Schema::table('athletes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competition_category_id');
        });

        Schema::dropIfExists('competition_categories');
    }

    /**
     * Keep existing registrations: the old (weight, age, charge) combination
     * becomes the athlete's categories plus the bar of that charge.
     */
    private function migrateExistingData(): void
    {
        $athletes = DB::table('athletes')
            ->join('competition_categories', 'competition_categories.id', '=', 'athletes.competition_category_id')
            ->select('athletes.id', 'athletes.competition_id', 'athletes.sexe',
                'competition_categories.weight_category_id', 'competition_categories.age_category_id',
                'competition_categories.charge')
            ->get();

        foreach ($athletes as $athlete) {
            $bar = ['competition_id' => $athlete->competition_id, 'sexe' => $athlete->sexe, 'charge' => $athlete->charge];

            $barId = DB::table('bars')->where($bar)->value('id')
                ?? DB::table('bars')->insertGetId($bar + ['created_at' => now(), 'updated_at' => now()]);

            DB::table('athletes')->where('id', $athlete->id)->update([
                'weight_category_id' => $athlete->weight_category_id,
                'age_category_id' => $athlete->age_category_id,
                'bar_id' => $barId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::create('competition_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('weight_category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('age_category_id')->constrained()->cascadeOnDelete();
            $table->decimal('charge', 6, 2);
            $table->string('nom')->nullable();
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(
                ['competition_id', 'weight_category_id', 'age_category_id'],
                'competition_categories_unique_combo'
            );
        });

        // The athlete's bar choice cannot be mapped back onto a single
        // (weight, age) charge, so rolling back loses it.
        Schema::table('athletes', function (Blueprint $table) {
            $table->foreignId('competition_category_id')->nullable()->after('competition_id')
                ->constrained()->nullOnDelete();
            $table->dropConstrainedForeignId('bar_id');
            $table->dropConstrainedForeignId('age_category_id');
            $table->dropConstrainedForeignId('weight_category_id');
        });

        Schema::dropIfExists('bars');
    }
};
