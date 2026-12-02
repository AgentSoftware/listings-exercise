<?php

namespace App\Http\Requests;

use App\Enums\AlertFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateSavedSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
            ...ListingFilterRules::criteriaRules('present'),
            'alert_frequency' => ['required', new Enum(AlertFrequency::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...ListingFilterRules::criteriaMessages(),
            ...AlertFrequency::validationMessages(),
            'id.required' => 'Provide the saved search ID, for example 1.',
            'id.integer' => 'Saved search ID must be a whole number, for example 1.',
            'id.min' => 'Saved search ID must be greater than zero, for example 1.',
        ];
    }
}
