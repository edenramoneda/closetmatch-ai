<?php

namespace Database\Factories;

use App\Models\Outfit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Outfit>
 */
class OutfitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'occasion' => 'everyday',
            'preferred_style' => 'casual',
            'explanation' => fake()->sentence(),
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'is_saved' => false,
        ];
    }

    public function saved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_saved' => true,
        ]);
    }
}
