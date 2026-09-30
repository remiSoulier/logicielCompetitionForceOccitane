<?php

namespace App\Http\Requests\Admin;

use App\Services\CurrentCompetitionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompetitionCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $competitionId = app(CurrentCompetitionService::class)->getOrFail()->id;

        return [
            'weight_category_id' => [
                'required', 'integer',
                Rule::exists('weight_categories', 'id')->where('competition_id', $competitionId),
                Rule::unique('competition_categories')
                    ->where('competition_id', $competitionId)
                    ->where('age_category_id', $this->input('age_category_id'))
                    ->ignore($this->route('category')),
            ],
            'age_category_id' => [
                'required', 'integer',
                Rule::exists('age_categories', 'id')->where('competition_id', $competitionId),
            ],
            'charge' => ['required', 'numeric', 'min:0'],
            'nom' => ['nullable', 'string', 'max:255'],
            'ordre' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'weight_category_id.unique' => 'Cette combinaison catégorie de poids / catégorie d\'âge existe déjà.',
        ];
    }
}
