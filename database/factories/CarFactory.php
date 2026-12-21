<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Enums\VehicleType;
use App\Models\Car;
use Faker\Generator;
use Faker\Provider\FakeCar;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Arr;

/**
 * A Car factory for generating fake car data.
 *
 * @extends Factory<Car>
 */
class CarFactory extends Factory
{
    public function pending(): static
    {
        return $this->state(fn (): array => ['moderation_status' => ModerationStatus::Pending]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['moderation_status' => ModerationStatus::Approved]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['moderation_status' => ModerationStatus::Rejected]);
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        /** @var Generator $faker */
        $faker = $this->faker;

        $faker->addProvider(new FakeCar($faker));

        $v = $faker->vehicleArray();

        return [
            'year' => $faker->biasedNumberBetween(2010, 2026, 'sqrt'),
            'brand' => $v['brand'],
            'model' => $v['model'],
            'type' => Arr::random(VehicleType::values()),
            'price' => $faker->numberBetween(20000, 50000),
            'by_user_id' => $faker->numberBetween(1, 10),
        ];
    }
}
