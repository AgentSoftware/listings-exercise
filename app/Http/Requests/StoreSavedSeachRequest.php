<?php

namespace App\Http\Requests;

use App\Enums\AlertFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreSavedSeachRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            ...ListingFilterRules::criteriaRules('required'),
            'alert_frequency' => ['sometimes', 'required', new Enum(AlertFrequency::class)],
        ];
    }
}
