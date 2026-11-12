<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompetitionRequest extends FormRequest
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
            // Used to tell the loaders which plates to put on the bar.
            'poids_barre' => ['sometimes', 'required', 'numeric', 'min:0', 'max:50'],
            'poids_collier' => ['sometimes', 'required', 'numeric', 'min:0', 'max:5'],
        ];
    }
}
