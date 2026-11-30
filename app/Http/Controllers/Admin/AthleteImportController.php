<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Services\AthleteImportService;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Import of the online registrations: upload, preview, confirm.
 */
class AthleteImportController extends Controller
{
    public function __construct(
        private CurrentCompetitionService $currentCompetitionService,
        private AthleteImportService $importService,
    ) {}

    public function create(): View
    {
        return view('admin.athletes.import', ['competition' => $this->currentCompetitionService->getOrFail()]);
    }

    /**
     * Nothing is saved yet: the admin sees what each line will do.
     */
    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        $competition = $this->currentCompetitionService->getOrFail();
        $content = $request->file('fichier')->get();

        try {
            $plan = $this->importService->plan($competition, $this->importService->parse($content, $competition->usesBars()));
        } catch (DomainActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return view('admin.athletes.import-preview', [
            'competition' => $competition,
            'plan' => $plan,
            'counts' => $plan->countBy('action'),
            // The file goes back with the confirmation: nothing is kept on the server.
            'contenu' => base64_encode($content),
            'fichierNom' => $request->file('fichier')->getClientOriginalName(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['contenu' => ['required', 'string', 'max:3000000']]);
        $competition = $this->currentCompetitionService->getOrFail();

        try {
            // Planned again: the athletes may have changed since the preview.
            $plan = $this->importService->plan($competition, $this->importService->parse((string) base64_decode($request->input('contenu'), true), $competition->usesBars()));
        } catch (DomainActionException $e) {
            return redirect()->route('admin.athletes.import.create')->with('error', $e->getMessage());
        }

        $counts = $this->importService->apply($competition, $plan);

        return redirect()->route('admin.athletes.index')
            ->with('success', "Import terminé : {$counts['creer']} athlète(s) ajouté(s), {$counts['maj']} mis à jour.");
    }
}
