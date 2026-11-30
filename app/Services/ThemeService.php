<?php

namespace App\Services;

use App\Support\Theme;

/**
 * The theme of the page being shown: the organiser of its competition
 * (screens, régie, referees), else the organiser logged in, else the
 * default charter. Resolved once per request.
 */
class ThemeService
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService) {}

    public function current(): Theme
    {
        // Kept on the request itself: a long-lived process (or a test)
        // serving several requests never reuses another request's theme.
        $attributes = request()->attributes;

        if (! $attributes->has('fo_theme')) {
            $attributes->set('fo_theme', Theme::of($this->currentCompetitionService->get()?->owner ?? auth()->user()));
        }

        return $attributes->get('fo_theme');
    }
}
