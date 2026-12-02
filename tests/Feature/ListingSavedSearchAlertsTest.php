<?php

namespace Tests\Feature;

use App\Enums\AlertFrequency;
use App\Enums\ListingStatus;
use App\Enums\PropertyType;
use App\Jobs\CheckListingSavedSearches;
use App\Jobs\SendSavedSearchDigest;
use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ListingSavedSearchAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_listing_changes_leave_alert_fields_to_the_nightly_task(): void
    {
        Queue::fake();
        $this->travelTo(today()->setTime(3, 0));
        $search = SavedSearch::factory()->create([
            'criteria' => ['property_type' => 'flat'],
            'alert_frequency' => AlertFrequency::Daily,
            'created_at' => now()->subDay(),
        ]);
        $listing = Listing::factory()->create(['property_type' => PropertyType::Flat,
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        $listing->update(['status' => ListingStatus::Live]);
        $this->assertEquals(now(), $listing->listed_at);
        $this->travel(1)->minute();

        Queue::assertNothingPushed();
        (new CheckListingSavedSearches($listing->id))->handle();
        $search->refresh();
        $this->assertFalse($search->alerts_available);
        $this->assertNull($search->last_alert_sent_at);
        $this->assertNull($search->next_alert_at);

        $this->artisan('saved-searches:queue-digests')->assertSuccessful();

        $this->assertTrue($search->refresh()->alerts_available);
        $this->assertNull($search->last_alert_sent_at);
        $this->assertNull($search->last_checked_at);
        $this->assertEquals(today(), $search->next_alert_at);
        Queue::assertPushed(SendSavedSearchDigest::class, fn ($job) => $job->searchId === $search->id);
    }
}
