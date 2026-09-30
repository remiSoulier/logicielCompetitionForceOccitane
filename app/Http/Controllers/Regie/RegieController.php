<?php

namespace App\Http\Controllers\Regie;

use App\Http\Controllers\Controller;
use App\Services\CurrentCompetitionService;
use Illuminate\View\View;

class RegieController extends Controller
{
    public function __construct(private CurrentCompetitionService $currentCompetitionService)
    {
    }

    public function index(): View
    {
        $competition = $this->currentCompetitionService->getOrFail();

        return view('regie.index', ['competition' => $competition]);
    }
}
