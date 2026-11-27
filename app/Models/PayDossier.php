<?php

namespace App\Models;

use App\Enums\PaymentMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'employee_id', 'salaire_de_base', 'categorie_professionnelle', 'echelon',
    'taux_horaire', 'nb_personnes_charge', 'numero_ostie', 'nif',
    'payment_mode', 'bank_name', 'bank_account', 'mobile_money_number',
    'ind_fonction', 'ind_risque', 'ind_logement', 'ind_deplacement', 'ind_garde', 'ind_jour_ferie',
])]
class PayDossier extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'salaire_de_base' => 'decimal:2',
            'taux_horaire' => 'decimal:4',
            'nb_personnes_charge' => 'integer',
            'payment_mode' => PaymentMode::class,
            'ind_fonction' => 'decimal:2',
            'ind_risque' => 'decimal:2',
            'ind_logement' => 'decimal:2',
            'ind_deplacement' => 'decimal:2',
            'ind_garde' => 'decimal:2',
            'ind_jour_ferie' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
