<?php

namespace Database\Seeders;

use App\Enums\PayItemType;
use App\Models\PayConfig;
use App\Models\PayIrsaBracket;
use App\Models\PayItem;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Paramètres légaux de paie 2026 (barème IRSA, taux CNaPS/OSTIE/FMFP) et rubriques de base.
 * Peut être relancé sans risque — updateOrCreate sur les rubriques système.
 */
class PaySettingsSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::first()?->id ?? 1;
        $effectiveFrom = '2026-01-01';

        // Paramètres légaux
        $configs = [
            ['key' => 'cnaps_employee_rate',      'label' => 'Part salariale CNaPS',                  'value' => 0.02],
            ['key' => 'cnaps_employer_rate',      'label' => 'Part patronale CNaPS',                  'value' => 0.13],
            ['key' => 'ostie_employee_rate',      'label' => 'Part salariale OSTIE',                  'value' => 0.01],
            ['key' => 'ostie_employer_rate',      'label' => 'Part patronale OSTIE',                  'value' => 0.05],
            ['key' => 'fmfp_employer_rate',       'label' => 'Part patronale FMFP',                   'value' => 0.00],
            ['key' => 'cotisation_ceiling_coeff', 'label' => 'Plafond cotisation (× SMIG)',           'value' => 8],
            ['key' => 'salary_minimum',           'label' => 'Salaire minimum (SMIG) en Ar',          'value' => 400000],
            ['key' => 'irsa_minimum',             'label' => 'IRSA minimum de perception (Ar/mois)',  'value' => 3000],
            ['key' => 'irsa_charge_reduction',    'label' => 'Réduction IRSA par personne à charge (Ar/mois)', 'value' => 2000],
        ];

        foreach ($configs as $config) {
            PayConfig::firstOrCreate(
                ['key' => $config['key'], 'effective_from' => $effectiveFrom],
                ['label' => $config['label'], 'value' => $config['value'], 'created_by' => $adminId],
            );
        }

        // Barème IRSA 2026
        if (! PayIrsaBracket::where('effective_from', $effectiveFrom)->exists()) {
            $brackets = [
                ['min_amount' => 0,       'max_amount' => 350000,   'rate' => 0.00],
                ['min_amount' => 350001,  'max_amount' => 400000,   'rate' => 0.05],
                ['min_amount' => 400001,  'max_amount' => 500000,   'rate' => 0.10],
                ['min_amount' => 500001,  'max_amount' => 600000,   'rate' => 0.15],
                ['min_amount' => 600001,  'max_amount' => 4000000,  'rate' => 0.20],
                ['min_amount' => 4000001, 'max_amount' => null,     'rate' => 0.25],
            ];

            foreach ($brackets as $bracket) {
                PayIrsaBracket::create($bracket + ['effective_from' => $effectiveFrom, 'created_by' => $adminId]);
            }
        }

        // Rubriques de base
        $items = [
            // Gains
            ['code' => 'BASE',              'name' => 'Salaire de base',           'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => true,  'display_order' => 1],
            ['code' => 'ANCIENNETE',        'name' => 'Prime d\'ancienneté',       'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 2],
            ['code' => 'PRIME_RENDEMENT',   'name' => 'Prime de rendement',        'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 3],
            ['code' => 'PRIME_RESP',        'name' => 'Prime de responsabilité',   'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 4],
            ['code' => 'PRIME_GARDE',       'name' => 'Prime de garde',            'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 5],
            ['code' => 'IND_TRANSPORT',     'name' => 'Indemnité de transport',    'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => false, 'display_order' => 6],
            ['code' => 'IND_LOGEMENT',      'name' => 'Indemnité de logement',     'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => false, 'display_order' => 7],
            ['code' => 'IND_REPAS',         'name' => 'Indemnité de repas',        'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => false, 'display_order' => 8],
            ['code' => 'HEURES_SUP',        'name' => 'Heures supplémentaires',    'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 9],
            ['code' => 'RAPPEL',            'name' => 'Rappel de salaire',         'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => false, 'display_order' => 10],
            // Indemnités fixes (non soumises CNaPS/IRSA)
            ['code' => 'IND_FONCTION',      'name' => 'Indemnité de fonction',     'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 11],
            ['code' => 'IND_RISQUE',        'name' => 'Indemnité de risque',       'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 12],
            ['code' => 'IND_DEPLACEMENT',   'name' => 'Indemnité de déplacement',  'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 13],
            ['code' => 'IND_GARDE',         'name' => 'Indemnité de garde',        'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 14],
            ['code' => 'IND_JOUR_FERIE',    'name' => 'Indemnité de jour férié',   'type' => PayItemType::Gain,    'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 15],
            // Retenues
            ['code' => 'CNAPS_EMP',         'name' => 'Cotisation CNaPS (salarié)', 'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 50],
            ['code' => 'OSTIE_EMP',         'name' => 'Cotisation OSTIE (salarié)', 'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 51],
            ['code' => 'IRSA',              'name' => 'IRSA',                       'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 52],
            ['code' => 'RETENUE_ABSENCE',   'name' => 'Retenue pour absence',       'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => false, 'display_order' => 53],
            ['code' => 'AVANCE',            'name' => 'Remboursement avance/prêt',  'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => false, 'display_order' => 54],
        ];

        foreach ($items as $item) {
            PayItem::updateOrCreate(
                ['code' => $item['code']],
                ['name' => $item['name'], 'type' => $item['type']->value, 'is_cnaps_base' => $item['is_cnaps_base'],
                    'is_irsa_base' => $item['is_irsa_base'], 'is_capped' => $item['is_capped'],
                    'is_system' => $item['is_system'], 'is_active' => true, 'display_order' => $item['display_order']],
            );
        }
    }
}
