<?php

namespace App\Jobs;

use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckListingSavedSearches implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $listingId) {}

    public function handle(): void
    {
        $listing = Listing::query()->live()->with('branch')->find($this->listingId);

        if ($listing === null) {
            return;
        }

        SavedSearch::query()->where('alerts_available', false)->eachById(function (SavedSearch $search) use ($listing): void {
            if ($this->matches($listing, $search->criteria)) {
                SavedSearch::query()->whereKey($search->id)
                    ->where('alerts_available', false)
                    ->where('criteria', $search->getRawOriginal('criteria'))
                    ->update(['alerts_available' => true]);
            }
        });
    }

    /** @param array<array-key, mixed> $criteria */
    private function matches(Listing $listing, array $criteria): bool
    {
        foreach ($criteria as $filter => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $matches = match ($filter) {
                'property_type' => $listing->property_type->value === $value,
                'region' => $listing->branch->region === $value,
                'max_price' => is_numeric($value) && $listing->price <= $value,
                'min_bedrooms' => is_numeric($value) && $listing->bedrooms >= $value,
                default => false,
            };

            if ($matches === false) {
                return false;
            }
        }

        return true;
    }
}
