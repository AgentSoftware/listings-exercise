<?php

namespace App\Http\Actions;

use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

class MatchSavedSearchListing
{
    /** @return LazyCollection<int, Listing> */
    public function publishedListings(SavedSearch $search, Carbon $through): LazyCollection
    {
        $cutoff = $search->last_alert_sent_at ?? $search->created_at;
        if ($search->last_checked_at !== null && ($cutoff === null || $search->last_checked_at->gt($cutoff))) {
            $cutoff = $search->last_checked_at;
        }

        return Listing::query()->live()->with('branch')
            ->where('listed_at', '>', $cutoff)
            ->where('listed_at', '<=', $through)
            ->lazyById()->filter(fn (Listing $listing) => $this->matches($listing, $search->criteria));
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
