<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Faker\Provider\FakeCar;

class CarFactory extends Factory
{

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $this->faker->addProvider(new FakeCar($this->faker));
        $v = $this->faker->vehicleArray();

        return [
            'year' => $this->faker->biasedNumberBetween(2010, 2026, 'sqrt'),
            'brand' => $v['brand'],
            'model' => $v['model'],
            'type' => $this->faker->vehicleType,
            'price' => $this->faker->numberBetween(20000, 50000),
        ];
    }
}
