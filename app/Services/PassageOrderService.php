<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\Platform;
use Illuminate\Support\Collection;

/**
 * Computes the effective passage order from the passage groups:
 *
 * 1. groups in their "ordre", athletes without a group last;
 * 2. inside a group, lightest bar first (fewer plate changes);
 * 3. at equal bar, the manual order set by the admin (ordre_passage).
 *
 * An athlete's group is the one they were assigned to individually, or
 * else the group of their ranking category (bar × weight × age). The order
 * is always computed from the current data, so any change to a group, a
 * bar or a category is reflected immediately on the régie and TV screens.
 */
class PassageOrderService
{
    /**
     * The passage plan: one entry per group (plus a trailing entry with
     * group = null for athletes without a group), each with its athletes in
     * passage order. Forfaits are excluded.
     *
     * "assignments" tells, per athlete id, how they got into the group:
     * "individuel" or "categorie" (absent for athletes without a group).
     *
     * With a platform: only its groups; athletes without a group lift on
     * the first platform (as do groups not assigned to any platform).
     */
    public function plan(Competition $competition, ?Platform $platform = null): Collection
    {
        $groups = $competition->passageGroups()
            ->with(['categories.bar', 'categories.weightCategory', 'categories.ageCategory'])
            ->orderBy('ordre')->orderBy('id')->get()
            ->each(fn (PassageGroup $group) => $group->setRelation('categories', $group->categories
                ->sortBy(fn ($category) => [
                    $category->weightCategory->sexe === 'F' ? 0 : 1,
                    (float) ($category->bar?->charge ?? 0),
                    ...$category->weightCategory->sortKey(),
                    $category->ageCategory->ordre,
                ])
                ->values()));

        $groupByCategory = $groups
            ->flatMap(fn (PassageGroup $group) => $group->categories->mapWithKeys(fn ($category) => [$category->key() => $group->id]));

        $athletes = $competition->athletes()
            ->with(['weightCategory', 'ageCategory', 'bar'])
            ->where('statut', '!=', 'forfait')
            ->get()
            ->each(fn (Athlete $athlete) => $athlete->setRelation('competition', $competition));

        $assignments = [];
        $byGroup = $athletes->groupBy(function (Athlete $athlete) use ($groupByCategory, &$assignments) {
            if ($athlete->passage_group_id !== null) {
                $assignments[$athlete->id] = 'individuel';

                return $athlete->passage_group_id;
            }

            if ($categoryGroup = $groupByCategory->get($athlete->categoryKey() ?? '')) {
                $assignments[$athlete->id] = 'categorie';

                return $categoryGroup;
            }

            return 'none';
        });

        $plan = $groups
            ->map(fn (PassageGroup $group) => [
                'group' => $group,
                'athletes' => $this->sortWithinGroup($byGroup->get($group->id, collect())),
                'assignments' => $assignments,
            ])
            ->push([
                'group' => null,
                'athletes' => $this->sortWithinGroup($byGroup->get('none', collect())),
                'assignments' => $assignments,
            ]);

        if ($platform === null) {
            return $plan;
        }

        $first = $competition->platform()->id;

        return $plan->filter(fn (array $entry) => ($entry['group']?->plateau_id ?? $first) === $platform->id)->values();
    }

    /** The platform an athlete lifts on: their group's, or the first one. */
    public function platformFor(Athlete $athlete): Platform
    {
        $competition = $athlete->competition;
        $entry = $this->plan($competition)->first(fn (array $entry) => $entry['athletes']->contains('id', $athlete->id));
        // Not in the order (forfait): the first platform.
        $platformId = $entry ? $entry['group']?->plateau_id : null;

        return ($platformId ? Platform::find($platformId) : null) ?? $competition->platform();
    }

    /**
     * All athletes (forfaits excluded) in passage order.
     */
    public function orderedAthletes(Competition $competition): Collection
    {
        return $this->plan($competition)->flatMap(fn (array $entry) => $entry['athletes'])->values();
    }

    /**
     * Lightest bar first, then the manual order, then registration order.
     * In IPF (no bar) the lot number comes first: the order of each round is
     * computed from the declared weights by AttemptService.
     */
    private function sortWithinGroup(Collection $athletes): Collection
    {
        return $athletes
            ->sortBy([
                fn (Athlete $a, Athlete $b) => (float) ($a->bar?->charge ?? PHP_INT_MAX) <=> (float) ($b->bar?->charge ?? PHP_INT_MAX),
                fn (Athlete $a, Athlete $b) => ($a->numero_tirage ?? PHP_INT_MAX) <=> ($b->numero_tirage ?? PHP_INT_MAX),
                fn (Athlete $a, Athlete $b) => $a->ordre_passage <=> $b->ordre_passage,
                fn (Athlete $a, Athlete $b) => $a->id <=> $b->id,
            ])
            ->values();
    }
}
