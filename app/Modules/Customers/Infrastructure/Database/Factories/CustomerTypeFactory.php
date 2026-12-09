<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Database\Factories;

use App\Modules\Customers\Infrastructure\Persistence\Models\CustomerType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerType>
 */
final class CustomerTypeFactory extends Factory
{
    protected $model = CustomerType::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
            'sort_order' => fake()->numberBetween(0, 100),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
