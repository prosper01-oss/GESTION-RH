<?php

namespace Database\Factories;

use App\Enums\PaymentMode;
use App\Models\Employee;
use App\Models\PayDossier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayDossier>
 */
class PayDossierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'salaire_de_base' => fake()->randomElement([400000, 500000, 600000, 800000, 1000000]),
            'categorie_professionnelle' => fake()->randomElement(['Cadre', 'Technicien', 'Exécutant']),
            'echelon' => fake()->randomElement(['A', 'B', 'C']),
            'taux_horaire' => null,
            'nb_personnes_charge' => fake()->numberBetween(0, 4),
            'numero_ostie' => fake()->optional()->numerify('OSTIE-########'),
            'nif' => fake()->optional()->numerify('#########'),
            'payment_mode' => PaymentMode::Especes,
            'bank_name' => null,
            'bank_account' => null,
            'mobile_money_number' => null,
        ];
    }

    public function withSalary(int $salaire): static
    {
        return $this->state(fn (array $attributes): array => ['salaire_de_base' => $salaire]);
    }

    public function withCharges(int $nb): static
    {
        return $this->state(fn (array $attributes): array => ['nb_personnes_charge' => $nb]);
    }

    public function virement(): static
    {
        return $this->state(fn (array $attributes): array => [
            'payment_mode' => PaymentMode::Virement,
            'bank_name' => fake()->company(),
            'bank_account' => fake()->numerify('00000-#####-###########-##'),
        ]);
    }
}
