<?php

namespace App\Services\Paie;

use App\Models\Employee;
use App\Models\PayConfig;
use App\Models\PayDossier;
use App\Models\PayIrsaBracket;
use App\Models\PayItem;
use App\Models\PayPeriod;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\PayVariable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayCalculatorService
{
    /**
     * Calcule ou recalcule les bulletins de tous les employés actifs ayant un dossier de paie.
     * Chaque bulletin existant est remplacé.
     */
    public function calculatePeriod(PayPeriod $period): int
    {
        $date = Carbon::create($period->year, $period->month, 1);
        $params = PayConfig::allCurrentAt($date);
        $brackets = PayIrsaBracket::currentAt($date);

        if ($brackets->isEmpty()) {
            throw new RuntimeException('Aucun barème IRSA en vigueur pour cette période.');
        }

        $items = PayItem::query()->active()->orderBy('display_order')->get()->keyBy('id');

        $employees = Employee::query()
            ->where('status', 'actif')
            ->with('payDossier')
            ->get()
            ->filter(fn (Employee $e): bool => $e->payDossier !== null);

        $count = 0;

        DB::transaction(function () use ($period, $employees, $params, $brackets, $items, &$count): void {
            foreach ($employees as $employee) {
                $this->calculateForEmployee($period, $employee, $employee->payDossier, $params, $brackets, $items);
                $count++;
            }

            $period->update([
                'status' => 'calculee',
                'calculated_at' => now(),
            ]);
        });

        return $count;
    }

    /**
     * @param  array<string, string>  $params
     * @param  Collection<int, PayIrsaBracket>  $brackets
     * @param  Collection<int, PayItem>  $items
     */
    private function calculateForEmployee(
        PayPeriod $period,
        Employee $employee,
        PayDossier $dossier,
        array $params,
        Collection $brackets,
        Collection $items,
    ): Payslip {
        $variables = PayVariable::query()
            ->where('pay_period_id', $period->id)
            ->where('employee_id', $employee->id)
            ->get()
            ->keyBy('pay_item_id');

        // --- Gains ---
        $gainLines = collect();
        $brutCnapsBase = 0;
        $brutIrsaBase = 0;
        $brutTotal = 0;

        // Salaire de base toujours présent
        $baseItem = $items->first(fn (PayItem $i): bool => $i->code === 'BASE');
        if ($baseItem) {
            $gainLines->push([
                'pay_item_id' => $baseItem->id,
                'label' => $baseItem->name,
                'type' => 'gain',
                'base' => null,
                'rate' => null,
                'amount' => round((float) $dossier->salaire_de_base),
                'display_order' => $baseItem->display_order,
            ]);
            $brutTotal += (float) $dossier->salaire_de_base;
            if ($baseItem->is_cnaps_base) {
                $brutCnapsBase += (float) $dossier->salaire_de_base;
            }
            if ($baseItem->is_irsa_base) {
                $brutIrsaBase += (float) $dossier->salaire_de_base;
            }
        }

        // Indemnités fixes du dossier de paie
        $fixedAllowances = [
            'ind_fonction' => 'IND_FONCTION',
            'ind_risque' => 'IND_RISQUE',
            'ind_logement' => 'IND_LOGEMENT',
            'ind_deplacement' => 'IND_DEPLACEMENT',
            'ind_garde' => 'IND_GARDE',
            'ind_jour_ferie' => 'IND_JOUR_FERIE',
        ];

        foreach ($fixedAllowances as $field => $code) {
            $amount = round((float) ($dossier->$field ?? 0));
            if ($amount <= 0) {
                continue;
            }
            $item = $items->first(fn (PayItem $i): bool => $i->code === $code);
            if (! $item) {
                continue;
            }
            $gainLines->push([
                'pay_item_id' => $item->id,
                'label' => $item->name,
                'type' => 'gain',
                'base' => null,
                'rate' => null,
                'amount' => $amount,
                'display_order' => $item->display_order,
            ]);
            $brutTotal += $amount;
            if ($item->is_cnaps_base) {
                $brutCnapsBase += $amount;
            }
            if ($item->is_irsa_base) {
                $brutIrsaBase += $amount;
            }
        }

        // Éléments variables — gains
        foreach ($variables as $variable) {
            $item = $items->get($variable->pay_item_id);
            if (! $item || $item->type->value !== 'gain' || $item->code === 'BASE') {
                continue;
            }
            $amount = round((float) $variable->amount);
            $gainLines->push([
                'pay_item_id' => $item->id,
                'label' => $item->name,
                'type' => 'gain',
                'base' => null,
                'rate' => null,
                'amount' => $amount,
                'display_order' => $item->display_order,
            ]);
            $brutTotal += $amount;
            if ($item->is_cnaps_base) {
                $brutCnapsBase += $amount;
            }
            if ($item->is_irsa_base) {
                $brutIrsaBase += $amount;
            }
        }

        // --- Plafond cotisations ---
        $salaryMin = (float) ($params['salary_minimum'] ?? 400000);
        $ceilingCoeff = (float) ($params['cotisation_ceiling_coeff'] ?? 8);
        $ceiling = $salaryMin * $ceilingCoeff;
        $baseCnaps = min($brutCnapsBase, $ceiling);

        // --- Cotisations salariales ---
        $cnapsEmployeeRate = (float) ($params['cnaps_employee_rate'] ?? 0.02);
        $ostieEmployeeRate = (float) ($params['ostie_employee_rate'] ?? 0.01);
        $cnapsEmployerRate = (float) ($params['cnaps_employer_rate'] ?? 0.13);
        $ostieEmployerRate = (float) ($params['ostie_employer_rate'] ?? 0.05);
        $fmfpEmployerRate = (float) ($params['fmfp_employer_rate'] ?? 0.01);

        $cnapsEmployee = round($baseCnaps * $cnapsEmployeeRate);
        $ostieEmployee = round($baseCnaps * $ostieEmployeeRate);

        // --- IRSA ---
        $baseIrsa = max(0, $brutIrsaBase - $cnapsEmployee - $ostieEmployee);
        $irsa = $this->computeIrsa(
            $baseIrsa,
            $dossier->nb_personnes_charge,
            $brackets,
            (float) ($params['irsa_charge_reduction'] ?? 2000),
            (float) ($params['irsa_minimum'] ?? 3000),
        );

        // --- Retenues variables (avances, retenue absence…) ---
        $retenueLines = collect();
        $totalRetenues = $cnapsEmployee + $ostieEmployee + $irsa;

        foreach ($variables as $variable) {
            $item = $items->get($variable->pay_item_id);
            if (! $item || $item->type->value !== 'retenue') {
                continue;
            }
            $amount = round((float) $variable->amount);
            $retenueLines->push([
                'pay_item_id' => $item->id,
                'label' => $item->name,
                'type' => 'retenue',
                'base' => null,
                'rate' => null,
                'amount' => $amount,
                'display_order' => $item->display_order,
            ]);
            $totalRetenues += $amount;
        }

        // Lignes système : CNaPS, OSTIE, IRSA
        $cnapsItem = $items->first(fn (PayItem $i): bool => $i->code === 'CNAPS_EMP');
        $ostieItem = $items->first(fn (PayItem $i): bool => $i->code === 'OSTIE_EMP');
        $irsaItem = $items->first(fn (PayItem $i): bool => $i->code === 'IRSA');

        $systemRetenues = collect();
        if ($cnapsItem) {
            $systemRetenues->push(['pay_item_id' => $cnapsItem->id, 'label' => $cnapsItem->name, 'type' => 'retenue', 'base' => $baseCnaps, 'rate' => $cnapsEmployeeRate, 'amount' => $cnapsEmployee, 'display_order' => $cnapsItem->display_order]);
        }
        if ($ostieItem) {
            $systemRetenues->push(['pay_item_id' => $ostieItem->id, 'label' => $ostieItem->name, 'type' => 'retenue', 'base' => $baseCnaps, 'rate' => $ostieEmployeeRate, 'amount' => $ostieEmployee, 'display_order' => $ostieItem->display_order]);
        }
        if ($irsaItem) {
            $systemRetenues->push(['pay_item_id' => $irsaItem->id, 'label' => $irsaItem->name, 'type' => 'retenue', 'base' => $baseIrsa, 'rate' => null, 'amount' => $irsa, 'display_order' => $irsaItem->display_order]);
        }

        $netAPayer = $brutTotal - $totalRetenues;

        // --- Charges patronales ---
        $cnapsEmployer = round($baseCnaps * $cnapsEmployerRate);
        $ostieEmployer = round($baseCnaps * $ostieEmployerRate);
        $fmfpEmployer = round($brutCnapsBase * $fmfpEmployerRate);
        $coutEmployeur = $brutTotal + $cnapsEmployer + $ostieEmployer + $fmfpEmployer;

        // --- Persistance ---
        $payslip = Payslip::updateOrCreate(
            ['pay_period_id' => $period->id, 'employee_id' => $employee->id],
            [
                'salaire_de_base' => round((float) $dossier->salaire_de_base),
                'brut_total' => $brutTotal,
                'base_cnaps' => $baseCnaps,
                'cnaps_employee' => $cnapsEmployee,
                'cnaps_employer' => $cnapsEmployer,
                'ostie_employee' => $ostieEmployee,
                'ostie_employer' => $ostieEmployer,
                'fmfp_employer' => $fmfpEmployer,
                'base_irsa' => $baseIrsa,
                'irsa' => $irsa,
                'total_retenues' => $totalRetenues,
                'net_a_payer' => $netAPayer,
                'cout_employeur' => $coutEmployeur,
                'nb_personnes_charge' => $dossier->nb_personnes_charge,
            ],
        );

        $payslip->lines()->delete();
        $allLines = $gainLines->merge($systemRetenues)->merge($retenueLines)->sortBy('display_order');
        foreach ($allLines as $line) {
            PayslipLine::create(['payslip_id' => $payslip->id] + $line);
        }

        return $payslip;
    }

    /**
     * Calcul progressif de l'IRSA selon le barème en vigueur.
     *
     * @param  Collection<int, PayIrsaBracket>  $brackets
     */
    private function computeIrsa(
        float $baseIrsa,
        int $nbPersonnesCharge,
        Collection $brackets,
        float $chargeReduction,
        float $irsaMinimum,
    ): int {
        $grossIrsa = 0.0;

        foreach ($brackets as $bracket) {
            $min = (float) $bracket->min_amount;
            $max = $bracket->max_amount !== null ? (float) $bracket->max_amount : PHP_FLOAT_MAX;
            $rate = (float) $bracket->rate;

            if ($baseIrsa <= $min || $rate === 0.0) {
                continue;
            }

            $taxable = min($baseIrsa, $max) - $min;
            $grossIrsa += $taxable * $rate;
        }

        $netIrsa = $grossIrsa - ($nbPersonnesCharge * $chargeReduction);

        if ($netIrsa <= 0) {
            return 0;
        }

        // Application du minimum de perception
        return (int) round(max($netIrsa, $irsaMinimum));
    }
}
