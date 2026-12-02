# Saved-search architecture notes

## Current decisions

- The Laravel and Inertia app lets buyers create, view, edit, and soft-delete saved searches under the existing demo authentication. The shared header links to the paginated **Saved Searches** page, where **View Results** reopens the listings page with the saved filters. A **New Listings** badge indicates a pending digest.
- A search stores a name, JSON criteria, and a daily, weekly, or monthly alert frequency. Creation and updates share the listings page's validation rules. Matching requires every supplied filter to pass, with exact property type and branch region, an inclusive maximum price, and an inclusive minimum bedroom count. JSON fits optional filters but makes them harder to index individually.
- A single criteria field that only stores user-defined filters allows for future filters to be added without need to update existing saved searches.
- The listing model records `listed_at` when a listing becomes live and supplies it on creation for live listings without a publication date. The matcher uses that timestamp and requires listings to still be live. Routine edits to live listings leave the publication timestamp alone. The initial cutoff is the search's creation time, so existing listings are excluded from the first digest.

## Architectural decision for digest delivery

Use Laravel's scheduler to queue saved-search digests daily at 03:00 Europe/London. Each search's frequency determines its next due date. Sending through a queue keeps mail delivery out of the scheduled command and lets a supervised worker process the jobs separately.

The nightly task initializes missing due dates, checks active searches due that day, and queues a digest when there are matches. After a successful send, the job advances the cutoff, clears the pending flag, and schedules the next check. A transport failure leaves the digest pending. Jobs are unique per search, so a listing that matches two searches can still appear in both digests.

On a Unix host, add the Laravel scheduler to the application's crontab and run `php artisan queue:work` under a process supervisor.

```cron
* * * * * cd /path/to/listings-exercise && php artisan schedule:run
```

Set `MAIL_MAILER` and the mail transport credentials to deliver email. The local `log` mailer writes messages to the application log.

## Next steps

- Limit retries on digest emails at the user level. If digest emails bounce a set number of consecutive times, the scheduled task will stop attempting and log the change.
- Make scheduled alerts recoverable. The nightly command only selects searches due on the current date. A missed run or a digest that exhausts its retries can leave a search overdue indefinitely. Add catch-up behavior and a regression test.
- Give users an in-app view of the listings that triggered an alert. Consider deduplicating across overlapping searches so a user receives one alert per listing.
- Add filters for minimum price, number of bathrooms, and number of reception rooms. Use the same filter rules for listings and saved searches.
- Measure nightly query volume as searches grow. The scheduler and digest jobs check recent publications per due search, so overlapping search windows can repeat the same work.
