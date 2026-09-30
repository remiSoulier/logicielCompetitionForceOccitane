<?php

namespace App\Http\Controllers;

use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class LiveController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function show(): View
    {
        return view('live.index', ['competition' => $this->currentCompetitionService->get()]);
    }
}
