<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'pay_period_id', 'employee_id', 'salaire_de_base',
    'brut_total', 'base_cnaps', 'cnaps_employee', 'cnaps_employer',
    'ostie_employee', 'ostie_employer', 'fmfp_employer',
    'base_irsa', 'irsa', 'total_retenues', 'net_a_payer', 'cout_employeur',
    'nb_personnes_charge', 'nb_jours_travailles',
])]
class Payslip extends Model
{
    protected function casts(): array
    {
        return [
            'salaire_de_base' => 'decimal:2',
            'brut_total' => 'decimal:2',
            'base_cnaps' => 'decimal:2',
            'cnaps_employee' => 'decimal:2',
            'cnaps_employer' => 'decimal:2',
            'ostie_employee' => 'decimal:2',
            'ostie_employer' => 'decimal:2',
            'fmfp_employer' => 'decimal:2',
            'base_irsa' => 'decimal:2',
            'irsa' => 'decimal:2',
            'total_retenues' => 'decimal:2',
            'net_a_payer' => 'decimal:2',
            'cout_employeur' => 'decimal:2',
            'nb_personnes_charge' => 'integer',
            'nb_jours_travailles' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PayPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(PayPeriod::class, 'pay_period_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('display_order');
    }
}
