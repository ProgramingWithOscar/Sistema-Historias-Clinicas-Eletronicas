<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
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
            'document_type' => 'CC',
            'document_number' => (string) fake()->unique()->numberBetween(10_000_000, 99_999_999),
            // Adulto de 18 a 64 años: es el perfil de la estrategia por defecto (semana 15).
            // Una edad al azar hasta 85 hacía que algunas lecturas se juzgaran como
            // adulto mayor y las pruebas fallaran de forma intermitente.
            'birth_date' => fake()->dateTimeBetween('-64 years', '-19 years')->format('Y-m-d'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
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
}
