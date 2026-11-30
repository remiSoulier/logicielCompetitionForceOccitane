<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompetitionRequest;
use App\Http\Requests\Admin\UpdateCompetitionRequest;
use App\Models\Competition;
use App\Services\CompetitionService;
use App\Services\CurrentCompetitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CompetitionController extends Controller
{
    public function __construct(
        private CompetitionService $competitionService,
        private CurrentCompetitionService $currentCompetitionService,
    ) {}

    public function index(): View
    {
        return view('admin.competitions.index', [
            'competitions' => Competition::orderByDesc('date')->get(),
            'current' => $this->currentCompetitionService->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.competitions.create');
    }

    public function store(StoreCompetitionRequest $request): RedirectResponse
    {
        $competition = Competition::create($this->normalizeFormat($request->validated()));
        $this->currentCompetitionService->set($competition);

        return redirect()->route('admin.competitions.index')->with('success', 'Compétition créée.');
    }

    /**
     * The movement belongs to max reps (an IPF format has its own lifts),
     * and the name of a free movement to a free movement.
     */
    private function normalizeFormat(array $data): array
    {
        if (in_array($data['format'] ?? null, ['force_3', 'force_bench'], true)) {
            $data['mouvement'] = 'bench';
        }

        if (isset($data['mouvement']) && $data['mouvement'] !== 'libre') {
            $data['mouvement_libelle'] = null;
        }

        return $data;
    }

    public function edit(Competition $competition): View
    {
        return view('admin.competitions.edit', ['competition' => $competition]);
    }

    public function update(UpdateCompetitionRequest $request, Competition $competition): RedirectResponse
    {
        if ($competition->isTerminee()) {
            return back()->with('error', 'Une compétition terminée ne peut plus être modifiée.');
        }

        $data = $this->normalizeFormat($request->validated());

        // Results already recorded were obtained in this format on this
        // movement: they can no longer change once the competition started.
        if (! $competition->isEnPreparation()) {
            foreach (['format', 'mouvement'] as $field) {
                if (isset($data[$field]) && $data[$field] !== $competition->{$field}) {
                    return back()->withInput()->with('error', 'Le format et le mouvement ne peuvent plus changer une fois la compétition démarrée.');
                }
            }
        }

        $competition->update($data);

        return redirect()->route('admin.competitions.index')->with('success', 'Compétition mise à jour.');
    }

    public function destroy(Competition $competition): RedirectResponse
    {
        $competition->delete();

        return redirect()->route('admin.competitions.index')->with('success', 'Compétition supprimée.');
    }

    public function activate(Competition $competition): RedirectResponse
    {
        $this->currentCompetitionService->set($competition);

        return redirect()->route('admin.dashboard')->with('success', "« {$competition->nom} » est maintenant la compétition active.");
    }

    public function start(Competition $competition): RedirectResponse
    {
        try {
            $this->competitionService->start($competition);
        } catch (DomainActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Compétition démarrée.');
    }

    public function close(Competition $competition): RedirectResponse
    {
        try {
            $this->competitionService->close($competition);
        } catch (DomainActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Compétition clôturée.');
    }
}
