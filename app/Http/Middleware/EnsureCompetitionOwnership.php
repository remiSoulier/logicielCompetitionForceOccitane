<?php

namespace App\Http\Middleware;

use App\Models\AccessCode;
use App\Models\AgeCategory;
use App\Models\Athlete;
use App\Models\Attempt;
use App\Models\Bar;
use App\Models\Competition;
use App\Models\PassageGroup;
use App\Models\PassageGroupCategory;
use App\Models\Platform;
use App\Models\WeightCategory;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An admin only reaches what belongs to their own competitions: a
 * competition, athlete, group, category, bar or attempt of another admin's
 * competition answers « not found ».
 */
class EnsureCompetitionOwnership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isAdmin()) {
            foreach ($request->route()?->parameters() ?? [] as $value) {
                $competition = $this->competitionOf($value);
                abort_if($competition && ! $competition->isManagedBy($user), 404);
            }
        }

        return $next($request);
    }

    private function competitionOf(mixed $value): ?Competition
    {
        return match (true) {
            $value instanceof Competition => $value,
            $value instanceof Athlete, $value instanceof PassageGroup, $value instanceof Bar,
            $value instanceof WeightCategory, $value instanceof AgeCategory => $value->competition,
            $value instanceof PassageGroupCategory => $value->group?->competition,
            $value instanceof Attempt => $value->athlete?->competition,
            $value instanceof AccessCode, $value instanceof Platform => $value->competition,
            default => null,
        };
    }
}
