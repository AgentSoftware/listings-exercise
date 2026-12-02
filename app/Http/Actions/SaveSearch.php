<?php

namespace App\Http\Actions;

use App\Enums\AlertFrequency;
use App\Models\SavedSearch;
use App\Models\User;

class SaveSearch
{
    /**
     * @param  array<array-key, mixed>  $criteria
     */
    public function __invoke(User $user, string $name, array $criteria, AlertFrequency $alertFrequency): SavedSearch
    {
        return $user->savedSearches()->create([
            'name' => $name,
            'criteria' => $criteria,
            'alert_frequency' => $alertFrequency,
        ]);
    }
}
