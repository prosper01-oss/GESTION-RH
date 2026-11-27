<?php

namespace App\Http\Requests\Paie;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayVariableRequest extends FormRequest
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
            'variables' => ['required', 'array'],
            'variables.*.employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'variables.*.pay_item_id' => ['required', 'integer', Rule::exists('pay_items', 'id')],
            'variables.*.amount' => ['required', 'numeric', 'min:0'],
            'variables.*.notes' => ['nullable', 'string', 'max:200'],
        ];
    }
}
