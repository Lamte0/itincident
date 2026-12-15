<?php

namespace Database\Factories;

use App\Models\Matricule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Matricule>
 */
class MatriculeFactory extends Factory
{
    protected $model = Matricule::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'matricule' => 'MAT' . strtoupper(Str::random(6)),
            'nom_prenoms' => fake()->name(),
            'telephone' => '+22507' . fake()->numerify('########'),
            'statut' => 'ACTIF',
            'service' => fake()->randomElement(['Informatique', 'Comptabilité', 'Budget', 'Trésorerie', 'Service Maintenance']),
        ];
    }

    /**
     * Indique que le matricule est inactif.
     */
    public function inactif(): static
    {
        return $this->state(fn (array $attributes) => [
            'statut' => 'INACTIF',
        ]);
    }
}
