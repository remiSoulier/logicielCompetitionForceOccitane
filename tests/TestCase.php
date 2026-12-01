<?php

namespace Tests;

use App\Models\AccessCode;
use App\Models\Competition;
use App\Services\AccessCodeService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A régie tablet connected with an access code to this competition
     * (the code already used on this device).
     */
    /** A device connected with a table code: « regie », « feuille » or « passage ». */
    protected function asRegie(Competition $competition, string $role = AccessCode::ROLE_REGIE): static
    {
        $code = app(AccessCodeService::class)->generate($competition, $role, null, null);
        $code->update(['utilise_le' => now()]);

        return $this->withSession([AccessCodeService::SESSION_KEY => $code->id]);
    }
}
