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
    protected function asRegie(Competition $competition): static
    {
        $code = app(AccessCodeService::class)->generate($competition, AccessCode::ROLE_REGIE, null, null);
        $code->update(['utilise_le' => now()]);

        return $this->withSession([AccessCodeService::SESSION_KEY => $code->id]);
    }
}
