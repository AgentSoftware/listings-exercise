<?php

namespace App\Console\Commands;

use App\Http\Actions\MatchSavedSearchListing;
use App\Jobs\SendSavedSearchDigest;
use App\Models\SavedSearch;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class QueueSavedSearchDigests extends Command
{
    protected $signature = 'saved-searches:queue-digests';

    protected $description = 'Queue digests for saved searches due today with available alerts';

    public function handle(MatchSavedSearchListing $matcher): void
    {
        $today = today('Europe/London');
        $date = $today->toDateString();
        $through = now()->startOfSecond()->subSecond();

        SavedSearch::query()->whereNull('next_alert_at')->eachById(function (SavedSearch $search) use ($today) {
            $firstDue = $search->created_at->copy()->setTimezone('Europe/London')
                ->startOfDay()->modify($search->alert_frequency->dateModifier());
            $search->next_alert_at = Carbon::parse($firstDue->max($today)->toDateString());
            $search->save();
        });

        SavedSearch::query()->where('alerts_available', false)->dueOn($date)
            ->eachById(function (SavedSearch $search) use ($matcher, $through, $today) {
                if ($matcher->publishedListings($search, $through)->isNotEmpty()) {
                    // The digest job still needs to read this window.
                    $search->alerts_available = true;
                } else {
                    $search->last_checked_at = $through;
                    $nextDue = $today->copy()->modify($search->alert_frequency->dateModifier());
                    $search->next_alert_at = Carbon::parse($nextDue->toDateString());
                }

                $search->save();
            });

        SavedSearch::query()->where('alerts_available', true)->dueOn($date)
            ->eachById(fn (SavedSearch $search) => SendSavedSearchDigest::dispatch($search->id, $date));
    }
}
