<?php

namespace Database\Factories;

use App\Models\ApiKey;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Para una clave que haya que usar en un test, mejor ApiKey::generate(), que
 * devuelve también la clave en claro.
 *
 * @extends Factory<ApiKey>
 */
class ApiKeyFactory extends Factory
{
    public function definition(): array
    {
        $plain = ApiKey::PREFIX.Str::random(40);

        return [
            'name' => fake()->randomElement(['mibilletera', 'agendaflex', 'huella']),
            'key_hash' => ApiKey::hash($plain),
            'last_four' => substr($plain, -4),
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()->subDay()]);
    }
}
