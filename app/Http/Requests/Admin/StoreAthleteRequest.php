<?php

namespace App\Http\Requests\Admin;

use App\Services\CurrentCompetitionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAthleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $competition = app(CurrentCompetitionService::class)->getOrFail();
        $competitionId = $competition->id;

        return [
            'prenom' => ['required', 'string', 'max:255'],
            'nom' => ['required', 'string', 'max:255'],
            'sexe' => ['required', 'in:M,F'],
            'date_naissance' => ['required', 'date'],
            // Measured at the weigh-in: may be unknown at registration.
            'poids' => ['nullable', 'numeric', 'min:0'],
            'club' => ['nullable', 'string', 'max:255'],
            // IPF division.
            'equipement' => ['sometimes', 'in:classique,equipe'],
            // Rack settings given at the weigh-in (hole numbers): the bench
            // press (or the max reps movement) and, in IPF, the squat.
            'hauteur_rack' => ['nullable', 'string', 'max:10'],
            'hauteur_securites' => ['nullable', 'string', 'max:10'],
            'hauteur_rack_squat' => ['nullable', 'string', 'max:10'],
            'hauteur_securites_squat' => ['nullable', 'string', 'max:10'],
            // Empty = automatic detection from bodyweight / birth date.
            'weight_category_id' => [
                'nullable', 'integer',
                Rule::exists('weight_categories', 'id')
                    ->where('competition_id', $competitionId)
                    ->where('sexe', $this->input('sexe')),
            ],
            'age_category_id' => [
                'nullable', 'integer',
                Rule::exists('age_categories', 'id')->where('competition_id', $competitionId),
            ],
            // Max reps: the bar chosen at registration, among those offered
            // to the athlete's sex. No bar in IPF (attempts are declared).
            'bar_id' => $competition->usesBars()
                ? [
                    'required', 'integer',
                    Rule::exists('bars', 'id')
                        ->where('competition_id', $competitionId)
                        ->where('sexe', $this->input('sexe')),
                ]
                : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'bar_id.required' => 'Choisissez la barre de l\'athlète.',
            'bar_id.exists' => 'Cette barre n\'est pas proposée pour le sexe de l\'athlète.',
            'weight_category_id.exists' => 'Cette catégorie de poids ne correspond pas au sexe de l\'athlète.',
        ];
    }
}
