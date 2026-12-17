<?php

namespace Database\Factories;

use App\Models\DeclarationDeletion;
use App\Models\Insurer;
use App\Models\Pharmacy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeclarationDeletion>
 */
class DeclarationDeletionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacy_id' => Pharmacy::factory(),
            'insurer_id' => Insurer::factory(),
            'period_year' => 2026,
            'period_month' => fake()->numberBetween(1, 12),
            'invoice_rank' => 2,
            'designation' => null,
            'invoice_reference' => null,
            'amount_invoiced' => fake()->numberBetween(2, 40) * 50_000,
            'amount_received' => 0,
            'invoice_deposited_on' => null,
            'payments' => [],
            'user_id' => null,
            'author_name' => fake()->name(),
        ];
    }
}
