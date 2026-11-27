<?php

namespace Tests\Feature;

use App\Enums\PayItemType;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\PayConfig;
use App\Models\PayIrsaBracket;
use App\Models\PayItem;
use App\Models\PayPeriod;
use App\Models\PayVariable;
use App\Services\Paie\PayCalculatorService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PayCalculatorServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private PayPeriod $period;

    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminId = $this->userWithRole(RoleName::ResponsablePayie)->id;
        $this->period = PayPeriod::factory()->forMonth(2026, 11)->create();

        $this->seedConfigs();
        $this->seedBrackets();
        $this->seedItems();
    }

    // ─── Calculs de base ──────────────────────────────────────────────────────

    public function test_returns_count_of_employees_processed(): void
    {
        Employee::factory()->withPayDossier(500000)->count(3)->create();

        $count = $this->service()->calculatePeriod($this->period);

        $this->assertSame(3, $count);
    }

    public function test_period_status_becomes_calculee_after_calculation(): void
    {
        Employee::factory()->withPayDossier(500000)->create();

        $this->service()->calculatePeriod($this->period);

        $this->assertSame('calculee', $this->period->fresh()->status->value);
    }

    public function test_inactive_employees_are_skipped(): void
    {
        Employee::factory()->withPayDossier(500000)->create();
        Employee::factory()->inactive()->withPayDossier(500000)->create();

        $count = $this->service()->calculatePeriod($this->period);

        $this->assertSame(1, $count);
    }

    public function test_employees_without_pay_dossier_are_skipped(): void
    {
        Employee::factory()->create(); // pas de dossier
        Employee::factory()->withPayDossier(500000)->create();

        $count = $this->service()->calculatePeriod($this->period);

        $this->assertSame(1, $count);
    }

    public function test_throws_when_no_irsa_brackets_exist(): void
    {
        PayIrsaBracket::query()->delete();
        Employee::factory()->withPayDossier(500000)->create();

        $this->expectException(RuntimeException::class);
        $this->service()->calculatePeriod($this->period);
    }

    // ─── Cotisations salariales ───────────────────────────────────────────────

    public function test_cnaps_employee_is_2_percent_of_base(): void
    {
        $emp = Employee::factory()->withPayDossier(500000)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(10000, (int) $payslip->cnaps_employee); // 2 % × 500 000
    }

    public function test_ostie_employee_is_1_percent_of_base(): void
    {
        $emp = Employee::factory()->withPayDossier(500000)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(5000, (int) $payslip->ostie_employee); // 1 % × 500 000
    }

    public function test_cnaps_base_is_capped_at_8_times_smig(): void
    {
        // 8 × 400 000 = 3 200 000 — plafond cotisation
        $emp = Employee::factory()->withPayDossier(5000000)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(3200000, (int) $payslip->base_cnaps);
        $this->assertSame(64000, (int) $payslip->cnaps_employee);  // 2 % × 3 200 000
        $this->assertSame(32000, (int) $payslip->ostie_employee);  // 1 % × 3 200 000
    }

    // ─── IRSA ─────────────────────────────────────────────────────────────────

    public function test_irsa_is_zero_below_irsa_threshold(): void
    {
        // Salaire 350 000 → base IRSA = 350 000 − 7 000 − 3 500 = 339 500 (< 350 001)
        $emp = Employee::factory()->withPayDossier(350000, 0)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(0, (int) $payslip->irsa);
    }

    public function test_irsa_minimum_applies_when_irsa_is_below_3000(): void
    {
        // Salaire 400 000 → base IRSA = 388 000
        // Bracket 350 001-400 000 (5 %) : 37 999 × 5 % = 1 899,95 → minimum 3 000
        $emp = Employee::factory()->withPayDossier(400000, 0)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(3000, (int) $payslip->irsa);
    }

    public function test_irsa_charge_reduction_per_dependent(): void
    {
        // Salaire 410 000, 2 charges : IRSA brut ~ 2 384,95 → net = 384,95 → 0
        $emp = Employee::factory()->withPayDossier(410000, 2)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(0, (int) $payslip->irsa);
    }

    public function test_irsa_is_computed_progressively(): void
    {
        // Salaire 500 000, 0 charges
        // base_irsa = 500 000 − 10 000 − 5 000 = 485 000
        // [350 001-400 000] 5 % × 49 999 = 2 499,95
        // [400 001-500 000] 10 % × 84 999 = 8 499,90
        // gross = 10 999,85 → round = 11 000
        $emp = Employee::factory()->withPayDossier(500000, 0)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(11000, (int) $payslip->irsa);
    }

    // ─── Net à payer ──────────────────────────────────────────────────────────

    public function test_net_a_payer_equals_brut_minus_total_retenues(): void
    {
        $emp = Employee::factory()->withPayDossier(500000, 0)->create();

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $expected = (int) $payslip->brut_total - (int) $payslip->total_retenues;
        $this->assertSame($expected, (int) $payslip->net_a_payer);
    }

    // ─── Éléments variables ───────────────────────────────────────────────────

    public function test_variable_gain_is_included_in_brut_total(): void
    {
        $emp = Employee::factory()->withPayDossier(500000, 0)->create();

        $primeItem = PayItem::factory()->create([
            'code' => 'PRIME_TEST',
            'name' => 'Prime test',
            'type' => PayItemType::Gain,
            'is_cnaps_base' => true,
            'is_irsa_base' => true,
            'is_capped' => false,
            'is_system' => false,
            'is_active' => true,
            'display_order' => 20,
        ]);

        PayVariable::create([
            'pay_period_id' => $this->period->id,
            'employee_id' => $emp->id,
            'pay_item_id' => $primeItem->id,
            'amount' => 50000,
            'created_by' => $this->adminId,
        ]);

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        $this->assertSame(550000, (int) $payslip->brut_total);
    }

    public function test_variable_retenue_is_included_in_total_retenues(): void
    {
        $emp = Employee::factory()->withPayDossier(500000, 0)->create();

        $avanceItem = PayItem::factory()->create([
            'code' => 'AVANCE_TEST',
            'name' => 'Avance test',
            'type' => PayItemType::Retenue,
            'is_cnaps_base' => false,
            'is_irsa_base' => false,
            'is_capped' => false,
            'is_system' => false,
            'is_active' => true,
            'display_order' => 60,
        ]);

        PayVariable::create([
            'pay_period_id' => $this->period->id,
            'employee_id' => $emp->id,
            'pay_item_id' => $avanceItem->id,
            'amount' => 20000,
            'created_by' => $this->adminId,
        ]);

        $this->service()->calculatePeriod($this->period);

        $payslip = $this->period->payslips()->where('employee_id', $emp->id)->first();
        // total_retenues = cnaps + ostie + irsa + avance = 10 000 + 5 000 + 11 000 + 20 000 = 46 000
        $this->assertSame(46000, (int) $payslip->total_retenues);
    }

    public function test_recalculation_replaces_existing_payslip(): void
    {
        $emp = Employee::factory()->withPayDossier(500000, 0)->create();

        $this->service()->calculatePeriod($this->period);
        $this->service()->calculatePeriod($this->period); // recalcul

        $count = $this->period->payslips()->where('employee_id', $emp->id)->count();
        $this->assertSame(1, $count);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function service(): PayCalculatorService
    {
        return app(PayCalculatorService::class);
    }

    private function seedConfigs(): void
    {
        $configs = [
            ['key' => 'cnaps_employee_rate',      'label' => 'CNaPS salarié',          'value' => 0.02],
            ['key' => 'cnaps_employer_rate',      'label' => 'CNaPS patronal',          'value' => 0.13],
            ['key' => 'ostie_employee_rate',      'label' => 'OSTIE salarié',           'value' => 0.01],
            ['key' => 'ostie_employer_rate',      'label' => 'OSTIE patronal',          'value' => 0.05],
            ['key' => 'fmfp_employer_rate',       'label' => 'FMFP',                   'value' => 0.00],
            ['key' => 'cotisation_ceiling_coeff', 'label' => 'Plafond coefficient',     'value' => 8],
            ['key' => 'salary_minimum',           'label' => 'SMIG',                   'value' => 400000],
            ['key' => 'irsa_minimum',             'label' => 'IRSA minimum',            'value' => 3000],
            ['key' => 'irsa_charge_reduction',    'label' => 'Réduction par charge',    'value' => 2000],
        ];

        foreach ($configs as $c) {
            PayConfig::create($c + ['effective_from' => '2026-01-01', 'created_by' => $this->adminId]);
        }
    }

    private function seedBrackets(): void
    {
        $brackets = [
            ['min_amount' => 0,       'max_amount' => 350000,   'rate' => 0.00],
            ['min_amount' => 350001,  'max_amount' => 400000,   'rate' => 0.05],
            ['min_amount' => 400001,  'max_amount' => 500000,   'rate' => 0.10],
            ['min_amount' => 500001,  'max_amount' => 600000,   'rate' => 0.15],
            ['min_amount' => 600001,  'max_amount' => 4000000,  'rate' => 0.20],
            ['min_amount' => 4000001, 'max_amount' => null,     'rate' => 0.25],
        ];

        foreach ($brackets as $b) {
            PayIrsaBracket::create($b + ['effective_from' => '2026-01-01', 'created_by' => $this->adminId]);
        }
    }

    private function seedItems(): void
    {
        $items = [
            ['code' => 'BASE',      'name' => 'Salaire de base',           'type' => PayItemType::Gain,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => true,  'display_order' => 1],
            ['code' => 'CNAPS_EMP', 'name' => 'Cotisation CNaPS (salarié)', 'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 50],
            ['code' => 'OSTIE_EMP', 'name' => 'Cotisation OSTIE (salarié)', 'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 51],
            ['code' => 'IRSA',      'name' => 'IRSA',                       'type' => PayItemType::Retenue, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 52],
        ];

        foreach ($items as $item) {
            PayItem::create(['is_active' => true] + $item + ['type' => $item['type']->value]);
        }
    }
}
