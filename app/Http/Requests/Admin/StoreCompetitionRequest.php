<?php

namespace App\Http\Requests\Admin;

use App\Models\Competition;
use App\Support\CategoryGrids;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'lieu' => ['nullable', 'string', 'max:255'],
            'format' => ['sometimes', 'required', Rule::in(Competition::AVAILABLE_FORMATS)],
            'mouvement' => ['sometimes', 'required', Rule::in(array_keys(Competition::MOUVEMENTS))],
            'mouvement_libelle' => [
                'nullable', 'string', 'max:60',
                Rule::requiredIf(fn () => $this->input('format', 'max_reps') === 'max_reps' && $this->input('mouvement') === 'libre'),
            ],
            // IPF: referees on tablets (1, 2 or 3).
            'nombre_arbitres' => ['sometimes', 'required', Rule::in([1, 2, 3])],
            // IPF: records homologable in this competition (up to this level).
            'niveau_records' => ['sometimes', 'required', Rule::in(['regional', 'national', 'international'])],
            // Age of the categories: on the day (WRPF) or in the year (IPF / FFForce).
            'age_au_jour' => ['sometimes', 'boolean'],
            // Used to tell the loaders which plates to put on the bar.
            'poids_barre' => ['sometimes', 'required', 'numeric', 'min:0', 'max:50'],
            'poids_collier' => ['sometimes', 'required', 'numeric', 'min:0', 'max:5'],
            // Federation category grid created with the competition.
            'grille' => ['nullable', Rule::in(array_keys(CategoryGrids::GRIDS))],
        ];
    }
}
