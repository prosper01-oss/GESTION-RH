<?php

namespace App\Http\Requests\Paie;

use App\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayDossierRequest extends FormRequest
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
            'salaire_de_base' => ['required', 'numeric', 'min:0'],
            'categorie_professionnelle' => ['nullable', 'string', 'max:100'],
            'echelon' => ['nullable', 'string', 'max:30'],
            'taux_horaire' => ['nullable', 'numeric', 'min:0'],
            'nb_personnes_charge' => ['required', 'integer', 'min:0', 'max:20'],
            'numero_ostie' => ['nullable', 'string', 'max:30'],
            'nif' => ['nullable', 'string', 'max:30'],
            'payment_mode' => ['required', Rule::enum(PaymentMode::class)],
            'bank_name' => ['nullable', 'string', 'max:100', 'required_if:payment_mode,virement'],
            'bank_account' => ['nullable', 'string', 'max:50', 'required_if:payment_mode,virement'],
            'mobile_money_number' => ['nullable', 'string', 'max:20', 'required_if:payment_mode,mobile_money'],
            'ind_fonction' => ['nullable', 'numeric', 'min:0'],
            'ind_risque' => ['nullable', 'numeric', 'min:0'],
            'ind_logement' => ['nullable', 'numeric', 'min:0'],
            'ind_deplacement' => ['nullable', 'numeric', 'min:0'],
            'ind_garde' => ['nullable', 'numeric', 'min:0'],
            'ind_jour_ferie' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
