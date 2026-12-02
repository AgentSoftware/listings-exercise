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
}
