<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCompetitionRequest;
use App\Http\Requests\Admin\UpdateCompetitionRequest;
use App\Models\Competition;
use App\Services\CategoryGridService;
use App\Services\CompetitionService;
use App\Services\CurrentCompetitionService;
use App\Services\OnlineRankingPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompetitionController extends Controller
{
    public function __construct(
        private CompetitionService $competitionService,
        private CurrentCompetitionService $currentCompetitionService,
    ) {}

    /** The admin's competitions: the home of the administration. */
    public function index(Request $request): View
    {
        return view('admin.competitions.index', [
            'competitions' => Competition::managedBy($request->user())
                ->withCount(['athletes' => fn ($q) => $q->where('statut', '!=', 'forfait')])
                ->orderByDesc('date')->orderByDesc('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.competitions.create');
    }

    public function store(StoreCompetitionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $grid = $data['grille'] ?? null;
        unset($data['grille']);

        $competition = Competition::create($this->normalizeFormat($data) + ['user_id' => $request->user()->id]);
        if ($grid) {
            app(CategoryGridService::class)->import($competition, $grid);
        }
        $this->currentCompetitionService->set($competition);

        return redirect()->route('admin.dashboard')->with('success', "« {$competition->nom} » créée : vous êtes dans la compétition.");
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

        return redirect()->route($this->isOpened($competition) ? 'admin.dashboard' : 'admin.competitions.index')
            ->with('success', 'Compétition mise à jour.');
    }

    public function destroy(Competition $competition): RedirectResponse
    {
        if ($this->isOpened($competition)) {
            $this->currentCompetitionService->leave();
        }

        $competition->delete();

        return redirect()->route('admin.competitions.index')->with('success', 'Compétition supprimée.');
    }

    /** « → » : enter the competition; the menu then works on it. */
    public function enter(Competition $competition): RedirectResponse
    {
        $this->currentCompetitionService->set($competition);

        return redirect()->route('admin.dashboard');
    }

    /** « ← Sortir » : back to the list of competitions. */
    public function leave(): RedirectResponse
    {
        $this->currentCompetitionService->leave();

        return redirect()->route('admin.competitions.index');
    }

    private function isOpened(Competition $competition): bool
    {
        return $this->currentCompetitionService->opened()?->id === $competition->id;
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

    /**
     * « Publier en ligne » / « Retirer du site »: the competition's own page
     * on the online ranking site, updated by the publication loop.
     */
    public function online(Competition $competition, OnlineRankingPublisher $publisher): RedirectResponse
    {
        if (! $publisher->isConfigured()) {
            return back()->with('error', 'Classement en ligne non configuré (CLASSEMENT_EN_LIGNE_URL et CLASSEMENT_EN_LIGNE_TOKEN dans .env).');
        }

        $competition->update(['en_ligne' => ! $competition->en_ligne]);

        if ($competition->en_ligne) {
            return back()->with('success', 'Compétition publiée : sa page en ligne se met à jour en quelques secondes ('.$competition->onlineUrl().').');
        }

        // Removed now when internet is there, otherwise by the publication loop.
        rescue(fn () => $publisher->unpublish($competition), report: false);

        return back()->with('success', 'Compétition retirée du site en ligne.');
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
