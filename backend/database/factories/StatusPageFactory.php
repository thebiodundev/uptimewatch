<?php

namespace Database\Factories;

use App\Models\StatusPage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StatusPage>
 */
class StatusPageFactory extends Factory
{
    protected $model = StatusPage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Status';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'description' => fake()->sentence(),
            'organization_name' => fake()->company(),
            'logo_path' => null,
            'brand_primary_color' => '#10B981',
            'brand_accent_color' => '#059669',
            'seo_title' => $name,
            'seo_description' => fake()->sentence(),
            'is_published' => false,
            'is_public' => true,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'is_published' => true,
            'is_public' => true,
        ]);
    }

    public function private(): static
    {
        return $this->state(fn (): array => [
            'is_public' => false,
        ]);
    }
}
