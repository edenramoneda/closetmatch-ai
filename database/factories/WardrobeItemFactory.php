<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Enums\ClothingCategory;
use App\Enums\ClothingStyle;
use App\Models\User;
use App\Models\WardrobeItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WardrobeItem>
 */
class WardrobeItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'image_path' => 'wardrobe/'.$this->faker->uuid().'.jpg',
            'original_filename' => 'clothing.jpg',
            'analysis_status' => AnalysisStatus::Pending,
            'category' => null,
            'primary_color' => null,
            'secondary_color' => null,
            'pattern' => null,
            'style' => null,
            'analysis' => null,
            'analyzed_at' => null,
        ];
    }

    public function analyzed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'analysis_status' => AnalysisStatus::Completed,
            'category' => ClothingCategory::Top,
            'primary_color' => 'navy',
            'secondary_color' => null,
            'pattern' => 'solid',
            'style' => ClothingStyle::Casual,
            'analysis' => [
                'category' => ClothingCategory::Top->value,
                'primary_color' => 'navy',
                'secondary_color' => null,
                'pattern' => 'solid',
                'style' => ClothingStyle::Casual->value,
            ],
            'analyzed_at' => now(),
        ]);
    }
}
