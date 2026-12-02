<?php

namespace Tests\Feature;

use App\Enums\AlertFrequency;
use App\Jobs\SendSavedSearchDigest;
use App\Models\Branch;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SavedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_only_active_searches_for_the_current_user_in_order(): void
    {
        Branch::factory()->create(['region' => 'York']);
        Branch::factory()->count(2)->create(['region' => 'Leeds']);
        $user = User::factory()->create();
        $older = SavedSearch::factory()->for($user)->create(['created_at' => now()->subDays(2)]);
        $searches = SavedSearch::factory(24)->for($user)->create(['created_at' => now()->subDay()]);
        SavedSearch::factory()->create();
        SavedSearch::factory()->for($user)->create()->delete();

        $this->actingAs($user)->get(route('search.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Search/Index')
                ->has('savedSearches.data', 24)
                ->where('savedSearches.data.0.id', $searches->last()->id)
                ->where('savedSearches.data.23.id', $searches->first()->id)
                ->where('savedSearches.links.next', route('search.index', ['page' => 2]))
                ->missing('savedSearches.meta.total')
                ->where('regions', ['Leeds', 'York'])
                ->missing('branches'));

        $this->get(route('search.index', ['page' => 2]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('savedSearches.data', 1)
                ->where('savedSearches.data.0.id', $older->id)
                ->where('savedSearches.links.prev', route('search.index', ['page' => 1]))
                ->where('savedSearches.links.next', null));
    }

    public function test_index_returns_an_empty_collection_when_the_user_has_no_searches(): void
    {
        $user = User::factory()->create();
        SavedSearch::factory()->create();

        $this->actingAs($user)->get(route('search.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Search/Index')
                ->where('savedSearches.data', [])
                ->where('savedSearches.links.next', null));
    }

    public function test_store_saves_a_search_for_the_current_user(): void
    {
        $user = User::factory()->create();
        $criteria = ['property_type' => 'flat', 'max_price' => 250_000, 'min_bedrooms' => 0, 'region' => 'Leeds'];

        $response = $this->actingAs($user)->postJson(route('search.save'), [
            'name' => 'Leeds flats',
            'criteria' => $criteria,
            'alert_frequency' => 'weekly',
            'user_id' => User::factory()->create()->id,
        ])->assertCreated()
            ->assertJsonPath('name', 'Leeds flats')
            ->assertJsonPath('criteria', $criteria)
            ->assertJsonPath('alert_frequency', 'weekly');

        $search = $user->savedSearches()->findOrFail($response->json('id'));
        $this->assertSame($criteria, $search->criteria);
        $this->assertFalse($search->alerts_available);
        $this->assertNull($search->last_alert_sent_at);
        $this->assertNull($search->next_alert_at);
    }

    public function test_store_rejects_missing_name_and_criteria(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('search.save'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'criteria'])
            ->assertJsonPath('errors.name.0', 'Enter a search name, for example Leeds flats.')
            ->assertJsonPath('errors.criteria.0', 'Provide at least one listing filter, for example {"max_price": 250000}.');

        $this->assertDatabaseCount('saved_searches', 0);
    }

    public function test_update_saves_filters_and_frequency_for_the_current_user(): void
    {
        $this->travelTo(today('Europe/London')->setDate(2026, 2, 10)->setTime(12, 0));
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create([
            'criteria' => ['property_type' => 'flat'],
            'alert_frequency' => AlertFrequency::Daily,
            'alerts_available' => true,
            'last_alert_sent_at' => today()->subDay(),
            'last_checked_at' => today()->subHours(2),
            'next_alert_at' => today(),
        ]);
        $criteria = ['property_type' => 'detached', 'min_bedrooms' => 3];

        $this->actingAs($user)->from(route('search.index'))->patchJson(route('search.update'), [
            'id' => $search->id,
            'criteria' => $criteria,
            'alert_frequency' => 'monthly',
        ])->assertStatus(303)->assertRedirect(route('search.index'));

        $search->refresh();
        $this->assertSame($criteria, $search->criteria);
        $this->assertSame(AlertFrequency::Monthly, $search->alert_frequency);
        $this->assertFalse($search->alerts_available);
        $this->assertEquals(today()->subDay(), $search->last_alert_sent_at);
        $this->assertNull($search->last_checked_at);
        $this->assertEquals(today()->addMonth(), $search->next_alert_at);
    }

    public function test_frequency_only_edit_reschedules_from_the_london_calendar_date(): void
    {
        $this->travelTo(today('UTC')->setDate(2026, 7, 10)->setTime(23, 30));
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create([
            'criteria' => ['max_price' => 250_000],
            'alert_frequency' => AlertFrequency::Monthly,
            'alerts_available' => true,
            'last_checked_at' => now()->subDay(),
            'next_alert_at' => today()->addWeeks(3),
        ]);

        $this->actingAs($user)->patchJson(route('search.update'), [
            'id' => $search->id,
            'criteria' => $search->criteria,
            'alert_frequency' => 'daily',
        ])->assertStatus(303);

        $search->refresh();
        $this->assertEquals('2026-07-12 00:00:00', $search->next_alert_at->toDateTimeString());
        $this->assertTrue($search->alerts_available);
        $this->assertEquals(now()->subDay(), $search->last_checked_at);
    }

    public function test_editing_criteria_invalidates_a_pending_digest_and_allows_a_new_check(): void
    {
        $this->travelTo(today('Europe/London')->setDate(2026, 2, 10)->setTime(12, 0));
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create([
            'criteria' => ['region' => 'Leeds'],
            'alert_frequency' => AlertFrequency::Weekly,
            'alerts_available' => true,
            'next_alert_at' => today(),
        ]);

        $this->actingAs($user)->patchJson(route('search.update'), [
            'id' => $search->id,
            'criteria' => ['region' => 'York'],
            'alert_frequency' => 'weekly',
        ])->assertStatus(303);

        Mail::shouldReceive('raw')->never();
        $this->app->call([new SendSavedSearchDigest($search->id, today()->toDateString()), 'handle']);

        $this->assertFalse($search->refresh()->alerts_available);
        $this->assertEquals(today()->addDay(), $search->next_alert_at);
    }

    #[DataProvider('invalidSearchData')]
    public function test_store_and_update_reject_invalid_data(array $input, string $error, string $example): void
    {
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create();
        $data = $input + [
            'id' => $search->id,
            'name' => 'Example search',
            'criteria' => ['max_price' => 250_000],
            'alert_frequency' => 'weekly',
        ];

        $this->actingAs($user)->postJson(route('search.save'), $data)
            ->assertUnprocessable()->assertJsonValidationErrors([$error => $example]);

        $this->patchJson(route('search.update'), $data)
            ->assertUnprocessable()->assertJsonValidationErrors([$error => $example]);

        $this->assertDatabaseCount('saved_searches', 1);
        $this->assertSame($search->criteria, $search->fresh()->criteria);
        $this->assertSame($search->alert_frequency, $search->fresh()->alert_frequency);
    }

    public static function invalidSearchData(): array
    {
        return [
            'non-array criteria' => [['criteria' => 'flat'], 'criteria', '{"max_price": 250000}'],
            'unsupported filter' => [['criteria' => ['page' => 2]], 'criteria', '{"max_price": 250000}'],
            'unknown property type' => [['criteria' => ['property_type' => 'castle']], 'criteria.property_type', 'Example: flat.'],
            'negative price' => [['criteria' => ['max_price' => -1]], 'criteria.max_price', 'for example 250000'],
            'too many bedrooms' => [['criteria' => ['min_bedrooms' => 21]], 'criteria.min_bedrooms', 'for example 2'],
            'non-string region' => [['criteria' => ['region' => 123]], 'criteria.region', 'for example Leeds'],
            'unknown frequency' => [['alert_frequency' => 'yearly'], 'alert_frequency', 'Example: weekly.'],
        ];
    }

    public function test_store_reports_a_cancelled_insert(): void
    {
        $user = User::factory()->create();
        SavedSearch::creating(fn () => false);

        $this->actingAs($user)->postJson(route('search.save'), [
            'name' => 'Leeds flats',
            'criteria' => ['property_type' => 'flat'],
        ])->assertStatus(500)
            ->assertJsonPath('message', 'Could not save the search. Please try again.');

        $this->assertDatabaseCount('saved_searches', 0);
    }

    public function test_update_reports_a_cancelled_write(): void
    {
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create(['alert_frequency' => AlertFrequency::Daily]);
        SavedSearch::updating(fn () => false);

        $this->actingAs($user)->patchJson(route('search.update'), [
            'id' => $search->id,
            'criteria' => ['property_type' => 'flat'],
            'alert_frequency' => 'weekly',
        ])->assertStatus(500)
            ->assertJsonPath('message', 'Could not update the search. Please try again.');

        $this->assertSame(AlertFrequency::Daily, $search->fresh()->alert_frequency);
    }

    public function test_destroy_soft_deletes_the_current_users_search(): void
    {
        $user = User::factory()->create();
        $search = SavedSearch::factory()->for($user)->create();

        $this->actingAs($user)->delete(route('search.delete', $search))
            ->assertStatus(303)->assertRedirect(route('search.index'));

        $this->assertSoftDeleted($search);
    }

    public function test_update_and_destroy_cannot_modify_another_users_search(): void
    {
        $user = User::factory()->create();
        $search = SavedSearch::factory()->create();

        $this->actingAs($user)->patchJson(route('search.update'), [
            'id' => $search->id,
            'criteria' => ['region' => 'York'],
            'alert_frequency' => 'weekly',
        ])->assertNotFound();

        $this->deleteJson(route('search.delete', $search))->assertNotFound();

        $this->assertNotSoftDeleted($search);
        $this->assertSame($search->criteria, $search->fresh()->criteria);
        $this->assertSame($search->alert_frequency, $search->fresh()->alert_frequency);
    }
}
