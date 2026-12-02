<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckListingSavedSearches implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $listingId) {}

    public function handle(): void
    {
        // Allow jobs queued before the nightly digest took over to drain safely.
    }
}
