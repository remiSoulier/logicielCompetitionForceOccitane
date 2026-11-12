<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passage groups (flights): an ordered list of groups of about twenty
 * athletes. A ranking category (bar × weight × age) is assigned to a group,
 * and an athlete can be assigned individually to another one ("prime time").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passage_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('nom');
            $table->unsignedInteger('ordre')->default(0);
            $table->timestamps();
        });

        Schema::create('passage_group_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passage_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bar_id')->constrained()->cascadeOnDelete();
            $table->foreignId('weight_category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('age_category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // A ranking category belongs to one group at most.
            $table->unique(['bar_id', 'weight_category_id', 'age_category_id'], 'passage_group_categories_unique');
        });

        Schema::table('athletes', function (Blueprint $table) {
            // Individual assignment, which wins over the category's group.
            $table->foreignId('passage_group_id')->nullable()->after('bar_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('athletes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('passage_group_id');
        });

        Schema::dropIfExists('passage_group_categories');
        Schema::dropIfExists('passage_groups');
    }
};
