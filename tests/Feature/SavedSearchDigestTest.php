<?php

namespace Tests\Feature;

use App\Enums\AlertFrequency;
use App\Enums\PropertyType;
use App\Jobs\SendSavedSearchDigest;
use App\Models\Branch;
use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SavedSearchDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_delivery_keeps_the_alert_pending_and_preserves_send_dates(): void
    {
        Queue::fake();
        $this->travelTo(today()->setTime(3, 0));
        $search = SavedSearch::factory()->create([
            'criteria' => [],
            'last_alert_sent_at' => now()->subDay(),
            'last_checked_at' => now()->subHours(2),
            'next_alert_at' => today(),
            'alerts_available' => true,
        ]);
        Listing::factory()->live()->create(['listed_at' => now()->subHour()]);
        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('Mail transport failed.'));

        try {
            $this->app->call([new SendSavedSearchDigest($search->id, today()->toDateString()), 'handle']);
            $this->fail('Expected the mail transport failure to reach the queue worker.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Mail transport failed.', $exception->getMessage());
        }

        $this->assertTrue($search->refresh()->alerts_available);
        $this->assertEquals(now()->subDay(), $search->last_alert_sent_at);
        $this->assertEquals(now()->subHours(2), $search->last_checked_at);
        $this->assertEquals(today(), $search->next_alert_at);
    }

    public function test_empty_check_advances_the_cutoff_without_sending_an_alert(): void
    {
        Queue::fake();
        $this->travelTo(today()->setTime(3, 0));
        $search = SavedSearch::factory()->create([
            'criteria' => ['property_type' => 'flat'],
            'alert_frequency' => AlertFrequency::Daily,
            'created_at' => now()->subDay(),
            'next_alert_at' => today(),
        ]);
        $olderListing = Listing::factory()->live()->create([
            'property_type' => PropertyType::Detached,
            'listed_at' => now()->subHour(),
        ]);

        $this->artisan('saved-searches:queue-digests')->assertSuccessful();

        $this->assertEquals(now()->subSecond(), $search->refresh()->last_checked_at);
        $this->assertNull($search->last_alert_sent_at);
        Queue::assertNothingPushed();

        $olderListing->update(['property_type' => PropertyType::Flat]);
        $this->travel(1)->day();
        $this->artisan('saved-searches:queue-digests')->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertEquals(now()->subSecond(), $search->refresh()->last_checked_at);
    }

    public function test_only_due_searches_with_alerts_are_queued(): void
    {
        Queue::fake();
        $this->travelTo(today()->setTime(3, 0));
        $due = SavedSearch::factory()->create(['next_alert_at' => today(), 'alerts_available' => true]);
        SavedSearch::factory()->create(['next_alert_at' => today()->addDay(), 'alerts_available' => true]);
        SavedSearch::factory()->create(['next_alert_at' => today()->subDay(), 'alerts_available' => true]);
        SavedSearch::factory()->create(['next_alert_at' => today()]);

        $this->artisan('saved-searches:queue-digests')->assertSuccessful();

        Queue::assertPushed(SendSavedSearchDigest::class, 1);
        Queue::assertPushed(SendSavedSearchDigest::class, fn ($job) => $job->searchId === $due->id);
    }

    public function test_digest_includes_only_recent_matching_live_listings_and_advances_the_schedule(): void
    {
        Queue::fake();
        $this->travelTo(today()->setTime(3, 0));
        $search = SavedSearch::factory()->create([
            'criteria' => ['property_type' => 'flat'],
            'alert_frequency' => AlertFrequency::Weekly,
            'last_alert_sent_at' => now()->subDay(),
            'next_alert_at' => today(),
            'alerts_available' => true,
        ]);
        Listing::factory()->live()->create(['address_line_1' => 'New matching address', 'property_type' => PropertyType::Flat,
            'listed_at' => now()->subHour()]);
        $olderListing = Listing::factory()->live()->create(['property_type' => PropertyType::Flat, 'listed_at' => now()->subDays(2)]);
        $olderListing->update(['address_line_1' => 'Updated matching address', 'updated_at' => now()->subHour()]);
        Listing::factory()->live()->create(['address_line_1' => 'Nonmatching address', 'property_type' => PropertyType::Detached,
            'listed_at' => now()->subHour()]);

        $job = new SendSavedSearchDigest($search->id, today()->toDateString());
        $this->app->call([$job, 'handle']);
        $this->app->call([$job, 'handle']);

        $messages = Mail::getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages->first()->getOriginalMessage();
        $this->assertSame($search->user->email, $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('New matching address', $email->getTextBody());
        $this->assertStringNotContainsString('Updated matching address', $email->getTextBody());
        $this->assertStringNotContainsString('Nonmatching address', $email->getTextBody());
        $this->assertFalse($search->refresh()->alerts_available);
        $this->assertEquals(now()->subSecond(), $search->last_alert_sent_at);
        $this->assertEquals(now()->subSecond(), $search->last_checked_at);
        $this->assertEquals(now()->addWeek(), $search->next_alert_at);
    }

    #[DataProvider('digestMatchCounts')]
    public function test_digest_shows_up_to_three_listings_and_links_to_additional_matches(int $matchCount): void
    {
        $this->travelTo(today()->setTime(3, 0));
        $criteria = ['region' => 'Greater Manchester', 'min_bedrooms' => 0, 'max_price' => 250000];
        $search = SavedSearch::factory()->create([
            'criteria' => $criteria + ['property_type' => null],
            'created_at' => now()->subDay(),
            'next_alert_at' => today(),
            'alerts_available' => true,
        ]);
        $branch = Branch::factory()->create(['region' => $criteria['region']]);
        $listings = Listing::factory()->live()->for($branch)->count($matchCount)->create([
            'listed_at' => now()->subHour(),
            'price' => 200000,
        ]);

        $this->app->call([new SendSavedSearchDigest($search->id, today()->toDateString()), 'handle']);

        $messages = Mail::getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $body = $messages->first()->getOriginalMessage()->getTextBody();
        foreach ($listings->take(3) as $listing) {
            $this->assertStringContainsString(route('listings.show', $listing), $body);
        }
        foreach ($listings->slice(3) as $listing) {
            $this->assertStringNotContainsString(route('listings.show', $listing), $body);
        }

        if ($matchCount > 3) {
            $this->assertStringContainsString('More new listings match this search.', $body);
            $this->assertStringContainsString(route('listings.index', $criteria), $body);
        } else {
            $this->assertStringNotContainsString('More new listings match this search.', $body);
            $this->assertStringNotContainsString(route('listings.index', $criteria), $body);
        }
    }

    public static function digestMatchCounts(): array
    {
        return [
            'exactly three matches' => [3],
            'more than three matches' => [5],
        ];
    }
}
