<?php

namespace App\Http\Requests\Admin;

use App\Services\CurrentCompetitionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $competitionId = app(CurrentCompetitionService::class)->getOrFail()->id;

        return [
            'sexe' => ['required', 'in:M,F'],
            'charge' => [
                'required', 'numeric', 'min:0', 'max:9999',
                Rule::unique('bars')
                    ->where('competition_id', $competitionId)
                    ->where('sexe', $this->input('sexe')),
            ],
            'ordre' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'charge.unique' => 'Cette barre est déjà proposée pour ce sexe.',
        ];
    }
}
