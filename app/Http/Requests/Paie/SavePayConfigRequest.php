<?php

namespace App\Http\Requests\Paie;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayConfigRequest extends FormRequest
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
            'key' => ['required', 'string', 'max:60'],
            'label' => ['required', 'string', 'max:150'],
            'value' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date', Rule::unique('pay_configs')->where(fn ($q) => $q->where('key', $this->key))],
        ];
    }
}
