<?php

namespace App\Jobs;

use App\Http\Actions\MatchSavedSearchListing;
use App\Models\SavedSearch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

class SendSavedSearchDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const LISTING_LIMIT = 3;

    public function __construct(public int $searchId, public string $dueDate) {}

    public function uniqueId(): string
    {
        return (string) $this->searchId;
    }

    public function handle(MatchSavedSearchListing $matcher): void
    {
        $search = SavedSearch::query()->with('user')->where('alerts_available', true)
            ->dueOn($this->dueDate)->find($this->searchId);

        if ($search === null) {
            return;
        }

        // Leave the current second open for listings saved while the digest is being built.
        $through = now()->startOfSecond()->subSecond();
        $lines = [];

        foreach ($matcher->publishedListings($search, $through) as $listing) {
            if (count($lines) === self::LISTING_LIMIT) {
                $criteria = array_filter($search->criteria, fn (mixed $value) => $value !== null && $value !== '');
                $lines[] = "More new listings match this search. View all matching listings:\n".route('listings.index', $criteria);

                break;
            }

            $lines[] = sprintf(
                '%s, %s %s — %s bedroom %s — £%s',
                $listing->address_line_1,
                $listing->city,
                $listing->postcode,
                $listing->bedrooms,
                $listing->property_type->label(),
                number_format($listing->price),
            )."\n".route('listings.show', $listing);
        }

        if ($lines !== []) {
            $sent = Mail::raw(implode("\n\n", $lines), function ($message) use ($search) {
                $message->to($search->user->email)
                    ->subject('Saved search digest: '.Str::squish($search->name ?? 'Your saved search'));
            });

            if ($sent === null) {
                throw new RuntimeException('The saved search digest was not sent.');
            }

            $search->last_alert_sent_at = $through;
        }

        $search->last_checked_at = $through;
        $search->alerts_available = false;
        $search->next_alert_at = now()->modify($search->alert_frequency->dateModifier());
        $search->save();
    }
}
