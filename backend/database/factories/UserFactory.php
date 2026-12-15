<?php

namespace Database\Factories;

use App\Models\Matricule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'UTILISATEUR',
            'service' => fake()->randomElement(['Informatique', 'Comptabilité', 'RH', 'Direction']),
            'telephone' => '+22507' . fake()->numerify('########'),
            'matricule' => 'USR' . strtoupper(Str::random(6)),
            'is_active' => true,
        ];
    }

    /**
     * Associer automatiquement le matricule au référentiel si non fourni.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->matricule && !$user->matricule_id) {
                $matricule = Matricule::firstOrCreate(
                    ['matricule' => strtoupper(trim($user->matricule))],
                    [
                        'nom_prenoms' => $user->name,
                        'telephone' => $user->telephone ?: '+2250700000000',
                        'statut' => 'ACTIF',
                        'service' => $user->service,
                    ]
                );

                $user->updateQuietly([
                    'matricule' => $matricule->matricule,
                    'matricule_id' => $matricule->id,
                    'telephone' => $matricule->telephone,
                ]);
            }
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user is an admin.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'ADMIN',
        ]);
    }

    /**
     * Indicate that the user is a chef de service.
     */
    public function chefService(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'CHEF_SERVICE',
        ]);
    }

    /**
     * Indicate that the user is a maintenancier.
     */
    public function maintenancier(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'MAINTENANCIER',
        ]);
    }

    /**
     * Indicate that the user is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
