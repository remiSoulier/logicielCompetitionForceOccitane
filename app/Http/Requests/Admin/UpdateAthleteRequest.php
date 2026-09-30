<?php

namespace App\Http\Requests\Admin;

use App\Services\CurrentCompetitionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAthleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $competitionId = app(CurrentCompetitionService::class)->getOrFail()->id;

        return [
            'prenom' => ['required', 'string', 'max:255'],
            'nom' => ['required', 'string', 'max:255'],
            'sexe' => ['required', 'in:M,F'],
            'date_naissance' => ['required', 'date'],
            'poids' => ['required', 'numeric', 'min:0'],
            'club' => ['nullable', 'string', 'max:255'],
            'competition_category_id' => [
                'nullable', 'integer',
                Rule::exists('competition_categories', 'id')->where('competition_id', $competitionId),
            ],
        ];
    }
}
