<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgeCategoryRequest extends FormRequest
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
            'nom' => ['required', 'string', 'max:255'],
            'age_min' => ['nullable', 'integer', 'min:0'],
            'age_max' => ['nullable', 'integer', 'min:0', Rule::when($this->filled('age_min'), 'gte:age_min')],
            'ordre' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
