<?php

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Enums\PropertyType;
use App\Jobs\CheckListingSavedSearches;
use App\Models\Branch;
use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ListingSavedSearchAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_creation_and_updates_dispatch_a_matching_job(): void
    {
        Queue::fake();

        $listing = Listing::factory()->create();
        $listing->update(['status' => ListingStatus::Live]);

        Queue::assertPushed(CheckListingSavedSearches::class, 2);
        Queue::assertPushed(CheckListingSavedSearches::class, fn (CheckListingSavedSearches $job) => $job->listingId === $listing->id && $job->afterCommit);
    }

    public function test_only_active_searches_matching_every_filter_are_flagged_for_live_listings(): void
    {
        $branch = Branch::factory()->create(['region' => 'Leeds']);
        $listing = Listing::factory()->for($branch)->create([
            'property_type' => PropertyType::Flat,
            'price' => 250_000,
            'bedrooms' => 2,
        ]);
        $criteria = ['property_type' => 'flat', 'max_price' => '250000', 'min_bedrooms' => '2', 'region' => 'Leeds'];
        $matching = SavedSearch::factory()->create(['criteria' => $criteria]);
        $nonMatching = SavedSearch::factory()->create(['criteria' => array_replace($criteria, ['min_bedrooms' => 3])]);
        $deleted = SavedSearch::factory()->create(['criteria' => $criteria]);
        $deleted->delete();

        (new CheckListingSavedSearches($listing->id))->handle();
        $this->assertFalse($matching->refresh()->alerts_available);

        $listing->update(['status' => ListingStatus::Live]);
        (new CheckListingSavedSearches($listing->id))->handle();

        $this->assertTrue($matching->refresh()->alerts_available);
        $this->assertFalse($nonMatching->refresh()->alerts_available);
        $this->assertFalse($deleted->refresh()->alerts_available);
    }
}
