<?php

namespace Database\Factories;

use App\Enums\AlertFrequency;
use App\Enums\PropertyType;
use App\Models\Branch;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedSearch>
 */
class SavedSearchFactory extends Factory
{
    protected $model = SavedSearch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $propertyType = fake()->randomElement(PropertyType::cases());
        $criteria = [
            'property_type' => $propertyType->value,
            'min_bedrooms' => fake()->numberBetween(1, 6),
            'max_price' => fake()->numberBetween(12, 95) * 10_000,
        ];

        $regions = Branch::query()->distinct()->pluck('region');

        if ($regions->isNotEmpty()) {
            $criteria['region'] = $regions->random();
        }

        return [
            'user_id' => User::factory(),
            'name' => fake()->words(3, true),
            'criteria' => $criteria,
            'alert_frequency' => fake()->randomElement(AlertFrequency::cases()),
        ];
    }
}
