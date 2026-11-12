<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWeightCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // The maximum is compared to the minimum only when there is one: the
        // lightest / youngest category has no lower bound.
        return [
            'sexe' => ['required', 'in:M,F'],
            'nom' => ['required', 'string', 'max:255'],
            'poids_min' => ['nullable', 'numeric', 'min:0'],
            'poids_max' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('poids_min'), 'gte:poids_min')],
            'ordre' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
