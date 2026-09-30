<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWeightCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sexe' => ['required', 'in:M,F'],
            'nom' => ['required', 'string', 'max:255'],
            'poids_min' => ['nullable', 'numeric', 'min:0'],
            'poids_max' => ['nullable', 'numeric', 'min:0', 'gte:poids_min'],
            'ordre' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
