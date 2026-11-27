<?php

namespace App\Http\Requests\Paie;

use App\Enums\PayItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayItemRequest extends FormRequest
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
        $item = $this->route('pay_item');

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_]+$/', Rule::unique('pay_items', 'code')->ignore($item)],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(PayItemType::class)],
            'is_cnaps_base' => ['required', 'boolean'],
            'is_irsa_base' => ['required', 'boolean'],
            'is_capped' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'display_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
