<?php

namespace Tests\Feature;

use App\Enums\AlertFrequency;
use App\Enums\PropertyType;
use App\Jobs\SendSavedSearchDigest;
use App\Models\Listing;
use App\Models\SavedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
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
            'next_alert_at' => today(),
            'alerts_available' => true,
        ]);
        Listing::factory()->live()->create(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('Mail transport failed.'));

        try {
            $this->app->call([new SendSavedSearchDigest($search->id, today()->toDateString()), 'handle']);
            $this->fail('Expected the mail transport failure to reach the queue worker.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Mail transport failed.', $exception->getMessage());
        }

        $this->assertTrue($search->refresh()->alerts_available);
        $this->assertEquals(now()->subDay(), $search->last_alert_sent_at);
        $this->assertEquals(today(), $search->next_alert_at);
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
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        Listing::factory()->live()->create(['address_line_1' => 'Updated matching address', 'property_type' => PropertyType::Flat,
            'created_at' => now()->subDays(2), 'updated_at' => now()->subHour()]);
        Listing::factory()->live()->create(['address_line_1' => 'Old address', 'property_type' => PropertyType::Flat,
            'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
        Listing::factory()->live()->create(['address_line_1' => 'Nonmatching address', 'property_type' => PropertyType::Detached,
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $job = new SendSavedSearchDigest($search->id, today()->toDateString());
        $this->app->call([$job, 'handle']);
        $this->app->call([$job, 'handle']);

        $messages = Mail::getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $email = $messages->first()->getOriginalMessage();
        $this->assertSame($search->user->email, $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('New matching address', $email->getTextBody());
        $this->assertStringContainsString('Updated matching address', $email->getTextBody());
        $this->assertStringNotContainsString('Old address', $email->getTextBody());
        $this->assertStringNotContainsString('Nonmatching address', $email->getTextBody());
        $this->assertFalse($search->refresh()->alerts_available);
        $this->assertEquals(now()->subSecond(), $search->last_alert_sent_at);
        $this->assertEquals(now()->addWeek(), $search->next_alert_at);
    }
}
