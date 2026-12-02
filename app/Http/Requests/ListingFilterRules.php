<?php

namespace App\Http\Requests;

use App\Enums\PropertyType;
use Illuminate\Validation\Rules\Enum;

class ListingFilterRules
{
    /**
     * @return array<string, list<string|Enum>>
     */
    public static function rules(): array
    {
        return [
            'property_type' => ['nullable', new Enum(PropertyType::class)],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'min_bedrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'region' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, list<string|Enum>>
     */
    public static function criteriaRules(string $presence): array
    {
        $filters = self::rules();
        $rules = [
            'criteria' => [$presence, 'array:'.implode(',', array_keys($filters))],
        ];

        foreach ($filters as $filter => $filterRules) {
            $rules['criteria.'.$filter] = $filterRules;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function criteriaMessages(): array
    {
        $filters = implode(', ', array_keys(self::rules()));
        $propertyTypes = implode(', ', array_column(PropertyType::cases(), 'value'));

        return [
            'criteria.required' => 'Provide at least one listing filter, for example {"max_price": 250000}.',
            'criteria.present' => 'Provide criteria, for example {"max_price": 250000}. Use an empty object to clear all filters.',
            'criteria.array' => 'Criteria must contain only these listing filters: '.$filters.'. Example: {"max_price": 250000}.',
            'criteria.property_type.'.Enum::class => 'Choose a property type from '.$propertyTypes.'. Example: flat.',
            'criteria.max_price.integer' => 'Maximum price must be a whole number in pounds, for example 250000.',
            'criteria.max_price.min' => 'Maximum price must be zero or more, for example 250000.',
            'criteria.min_bedrooms.integer' => 'Minimum bedrooms must be a whole number, for example 2.',
            'criteria.min_bedrooms.min' => 'Minimum bedrooms must be between 0 and 20, for example 2.',
            'criteria.min_bedrooms.max' => 'Minimum bedrooms must be between 0 and 20, for example 2.',
            'criteria.region.string' => 'Region must be text, for example Leeds.',
            'criteria.region.max' => 'Region must be no longer than 100 characters, for example Leeds.',
        ];
    }
}
