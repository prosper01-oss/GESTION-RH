<?php

namespace App\Http\Requests\Paie;

use Illuminate\Foundation\Http\FormRequest;

class SavePayIrsaBracketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date'],
            'brackets' => ['required', 'array', 'min:1'],
            'brackets.*.min_amount' => ['required', 'integer', 'min:0'],
            'brackets.*.max_amount' => ['nullable', 'integer', 'gt:brackets.*.min_amount'],
            'brackets.*.rate' => ['required', 'numeric', 'min:0', 'max:1'],
        ];
    }
}
