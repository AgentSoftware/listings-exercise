<?php

namespace App\Http\Actions;

use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

class MatchSavedSearchListing
{
    /** @return LazyCollection<int, Listing> */
    public function changedListings(SavedSearch $search, Carbon $through): LazyCollection
    {
        $cutoff = $search->last_alert_sent_at ?? $search->created_at;

        return Listing::query()->live()->with('branch')
            ->where(function ($query) use ($cutoff, $through) {
                $query->where('updated_at', '<=', $through)->where('updated_at', '>', $cutoff)
                    ->orWhere(fn ($query) => $query->where('created_at', '<=', $through)->where('created_at', '>', $cutoff));
            })->lazyById()->filter(fn (Listing $listing) => $this->matches($listing, $search->criteria));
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
