<?php

namespace Tests\Feature;

use App\Enums\PayItemType;
use App\Enums\PayPeriodStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\PayConfig;
use App\Models\PayIrsaBracket;
use App\Models\PayItem;
use App\Models\PayPeriod;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PayPeriodControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    // ─── Authentification & autorisations ────────────────────────────────────

    public function test_index_returns_401_without_session(): void
    {
        $this->getJson('/api/v1/paie/periods')->assertUnauthorized();
    }

    public function test_index_returns_403_for_personnel_role(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Personnel))
            ->getJson('/api/v1/paie/periods')
            ->assertForbidden();
    }

    public function test_index_returns_periods_for_paie_manager(): void
    {
        PayPeriod::factory()->count(2)->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->getJson('/api/v1/paie/periods')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    // ─── Ouverture de période ─────────────────────────────────────────────────

    public function test_store_creates_period_for_paie_manager(): void
    {
        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson('/api/v1/paie/periods', ['year' => 2026, 'month' => 11])
            ->assertCreated()
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.month', 11)
            ->assertJsonPath('data.status', 'ouverte');
    }

    public function test_cannot_create_duplicate_period(): void
    {
        PayPeriod::factory()->forMonth(2026, 11)->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson('/api/v1/paie/periods', ['year' => 2026, 'month' => 11])
            ->assertStatus(409);
    }

    public function test_store_returns_403_for_rh_role(): void
    {
        $this->actingAs($this->userWithRole(RoleName::RessourcesHumaines))
            ->postJson('/api/v1/paie/periods', ['year' => 2026, 'month' => 11])
            ->assertForbidden();
    }

    // ─── Calcul ───────────────────────────────────────────────────────────────

    public function test_calculate_processes_employees_and_updates_status(): void
    {
        $this->seedPaySettings();
        $period = PayPeriod::factory()->forMonth(2026, 11)->create();
        Employee::factory()->withPayDossier(500000)->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/calculate")
            ->assertOk()
            ->assertJsonPath('data.status', 'calculee');
    }

    public function test_calculate_is_forbidden_for_personnel(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->create();

        $this->actingAs($this->userWithRole(RoleName::Personnel))
            ->postJson("/api/v1/paie/periods/{$period->id}/calculate")
            ->assertForbidden();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_validate_changes_status_to_validee(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->calculee()->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', 'validee');
    }

    public function test_validate_fails_if_period_is_not_calculee(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->create(); // ouverte

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/validate")
            ->assertUnprocessable();
    }

    // ─── Clôture ─────────────────────────────────────────────────────────────

    public function test_close_changes_status_to_cloturee(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->validee()->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'cloturee');
    }

    public function test_close_fails_if_period_is_not_validee(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->calculee()->create();

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/close")
            ->assertUnprocessable();
    }

    // ─── Variables ───────────────────────────────────────────────────────────

    public function test_cannot_add_variables_on_cloturee_period(): void
    {
        $period = PayPeriod::factory()->forMonth(2026, 11)->create([
            'status' => PayPeriodStatus::Cloturee,
        ]);
        $emp = Employee::factory()->withPayDossier(500000)->create();
        $item = PayItem::factory()->create([
            'code' => 'PRIME_TEST', 'name' => 'Prime', 'type' => PayItemType::Gain->value,
            'is_cnaps_base' => true, 'is_irsa_base' => true, 'is_capped' => false,
            'is_system' => false, 'is_active' => true, 'display_order' => 10,
        ]);

        $this->actingAs($this->userWithRole(RoleName::ResponsablePayie))
            ->postJson("/api/v1/paie/periods/{$period->id}/variables", [
                'variables' => [['employee_id' => $emp->id, 'pay_item_id' => $item->id, 'amount' => 50000]],
            ])
            ->assertUnprocessable();
    }

    // ─── Helper ──────────────────────────────────────────────────────────────

    private function seedPaySettings(): void
    {
        $userId = $this->userWithRole(RoleName::ResponsablePayie)->id;

        $configs = [
            ['key' => 'cnaps_employee_rate',      'value' => 0.02, 'label' => 'CNaPS sal.'],
            ['key' => 'cnaps_employer_rate',      'value' => 0.13, 'label' => 'CNaPS pat.'],
            ['key' => 'ostie_employee_rate',      'value' => 0.01, 'label' => 'OSTIE sal.'],
            ['key' => 'ostie_employer_rate',      'value' => 0.05, 'label' => 'OSTIE pat.'],
            ['key' => 'fmfp_employer_rate',       'value' => 0.00, 'label' => 'FMFP'],
            ['key' => 'cotisation_ceiling_coeff', 'value' => 8,    'label' => 'Plafond'],
            ['key' => 'salary_minimum',           'value' => 400000, 'label' => 'SMIG'],
            ['key' => 'irsa_minimum',             'value' => 3000, 'label' => 'IRSA min'],
            ['key' => 'irsa_charge_reduction',    'value' => 2000, 'label' => 'Réd. charge'],
        ];

        foreach ($configs as $c) {
            PayConfig::create($c + ['effective_from' => '2026-01-01', 'created_by' => $userId]);
        }

        $brackets = [
            ['min_amount' => 0,       'max_amount' => 350000,   'rate' => 0.00],
            ['min_amount' => 350001,  'max_amount' => 400000,   'rate' => 0.05],
            ['min_amount' => 400001,  'max_amount' => 500000,   'rate' => 0.10],
            ['min_amount' => 500001,  'max_amount' => 600000,   'rate' => 0.15],
            ['min_amount' => 600001,  'max_amount' => 4000000,  'rate' => 0.20],
            ['min_amount' => 4000001, 'max_amount' => null,     'rate' => 0.25],
        ];

        foreach ($brackets as $b) {
            PayIrsaBracket::create($b + ['effective_from' => '2026-01-01', 'created_by' => $userId]);
        }

        $items = [
            ['code' => 'BASE',      'name' => 'Salaire de base',           'type' => PayItemType::Gain->value,    'is_cnaps_base' => true,  'is_irsa_base' => true,  'is_capped' => false, 'is_system' => true,  'display_order' => 1],
            ['code' => 'CNAPS_EMP', 'name' => 'Cotisation CNaPS (salarié)', 'type' => PayItemType::Retenue->value, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 50],
            ['code' => 'OSTIE_EMP', 'name' => 'Cotisation OSTIE (salarié)', 'type' => PayItemType::Retenue->value, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => true,  'is_system' => true,  'display_order' => 51],
            ['code' => 'IRSA',      'name' => 'IRSA',                       'type' => PayItemType::Retenue->value, 'is_cnaps_base' => false, 'is_irsa_base' => false, 'is_capped' => false, 'is_system' => true,  'display_order' => 52],
        ];

        foreach ($items as $item) {
            PayItem::create(['is_active' => true] + $item);
        }
    }
}
