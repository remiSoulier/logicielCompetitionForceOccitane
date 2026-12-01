<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainActionException;
use App\Http\Controllers\Controller;
use App\Models\BrokenRecord;
use App\Models\Record;
use App\Services\RecordImportService;
use App\Services\RecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The organiser's records: list, entry, CSV import, and the records beaten
 * in their competitions, to validate or reject.
 */
class RecordController extends Controller
{
    public function __construct(
        private RecordService $recordService,
        private RecordImportService $recordImportService,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['niveau', 'sexe', 'mouvement']);
        $records = Record::where('user_id', $request->user()->id)
            ->when($filters['niveau'] ?? null, fn ($q, $v) => $q->where('niveau', $v))
            ->when($filters['sexe'] ?? null, fn ($q, $v) => $q->where('sexe', $v))
            ->when($filters['mouvement'] ?? null, fn ($q, $v) => $q->where('mouvement', $v))
            ->get()
            ->sortBy(fn (Record $r) => [
                array_search($r->niveau, array_keys(Record::LEVELS), true), $r->equipement === 'equipe' ? 1 : 0, $r->sexe === 'F' ? 0 : 1,
                (float) ltrim($r->categorie_poids, '-+ kg'), str_starts_with($r->categorie_poids, '+') ? 1 : 0,
                $r->categorie_age, array_search($r->mouvement, array_keys(Record::LIFTS), true),
            ]);

        return view('admin.records.index', [
            'records' => $records,
            'filters' => $filters,
            'pending' => $this->recordService->pending($request->user()->id),
            'unofficial' => BrokenRecord::with(['record', 'athlete', 'competition'])->where('officiel', false)
                ->whereHas('record', fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->limit(20)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'niveau' => ['required', Rule::in(array_keys(Record::LEVELS))],
            'sexe' => ['required', Rule::in(['F', 'M'])],
            'equipement' => ['sometimes', Rule::in(['classique', 'equipe'])],
            'categorie_poids' => ['required', 'string', 'max:20'],
            'categorie_age' => ['required', 'string', 'max:30'],
            'mouvement' => ['required', Rule::in(array_keys(Record::LIFTS))],
            'charge' => ['required', 'numeric', 'min:0', 'max:1500'],
            'detenteur' => ['nullable', 'string', 'max:255'],
            'club' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
            'lieu' => ['nullable', 'string', 'max:255'],
        ]);

        $data['equipement'] ??= 'classique';
        $keys = ['niveau', 'sexe', 'equipement', 'categorie_poids', 'categorie_age', 'mouvement'];
        Record::updateOrCreate(['user_id' => $request->user()->id] + array_intersect_key($data, array_flip($keys)), array_diff_key($data, array_flip($keys)));

        return back()->with('success', 'Record enregistré.');
    }

    public function destroy(Request $request, Record $record): RedirectResponse
    {
        abort_unless($record->user_id === $request->user()->id, 404);
        $record->delete();

        return back()->with('success', 'Record supprimé.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['fichier' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);

        try {
            $result = $this->recordImportService->import($request->user(), $request->file('fichier')->get());
        } catch (DomainActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = "{$result['crees']} record(s) ajouté(s), {$result['mis_a_jour']} mis à jour.";

        return back()->with($result['erreurs'] ? 'error' : 'success', $result['erreurs'] ? $message.' '.implode(' ', array_slice($result['erreurs'], 0, 5)) : $message);
    }

    public function validateBroken(Request $request, BrokenRecord $broken): RedirectResponse
    {
        abort_unless($broken->record?->user_id === $request->user()->id, 404);

        try {
            $this->recordService->validate($broken);
        } catch (DomainActionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Record homologué : la table est à jour.');
    }

    public function reject(Request $request, BrokenRecord $broken): RedirectResponse
    {
        abort_unless($broken->record?->user_id === $request->user()->id, 404);
        $this->recordService->reject($broken);

        return back()->with('success', 'Record rejeté : la table ne change pas.');
    }
}
