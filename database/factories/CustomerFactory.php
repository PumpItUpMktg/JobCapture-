<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->firstName().' '.fake()->lastName();

        return [
            'site_id' => Site::factory(),
            'joby_customer_id' => (string) fake()->unique()->numberBetween(10000, 99999999),
            'full_name' => $name,
            'phone' => fake()->numerify('(###) ###-####'),
            'email' => fake()->safeEmail(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state' => fake()->randomElement(['PA', 'NJ', 'NY', 'DE', 'MD']),
            'display_name' => Customer::displayNameFor($name),
        ];
    }
}
