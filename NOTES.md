# Saved-search architecture notes

## Current decisions

- The Laravel and Inertia app lets buyers create, view, edit, and soft-delete saved searches. Ownership follows the resolved user, with the existing request-level demo user as a fallback. The shared header links to the paginated **Saved Searches** page. **View Results** shows all current matches, the **New Listings** badge signals a pending digest, and the digest contains the specific listings that triggered it.
- A search stores a name, JSON criteria, and a daily, weekly, or monthly alert frequency. Creation and updates share the listings page's validation rules. Matching requires every supplied filter to pass, with exact property type and branch region, an inclusive maximum price, and an inclusive minimum bedroom count. A maximum price captures the buyer's budget ceiling with one field. JSON lets new optional filters be added without rewriting existing searches, but makes individual criteria harder to index.
- **Backfill** is excluded. The matcher uses `listed_at` to find publications after the search's creation time and requires listings to still be live. The model records the publication time when status changes to live and supplies it for listings created live without a publication date. Routine edits leave that timestamp alone.

## Architectural decision for digest delivery

Use Laravel's scheduler to queue saved-search digests daily at 03:00 Europe/London. Each search's frequency determines its next due date. Sending through a queue keeps mail delivery out of the scheduled command and lets a supervised worker process the jobs separately.

The nightly task initializes missing due dates, checks active searches due that day, and queues a digest when there are matches. After a successful send, the job advances the cutoff, clears the pending flag, and schedules the next check. A transport failure leaves the digest pending. Each search gets its own digest to respect its configured cadence. Job uniqueness prevents concurrent queueing for the same search, while a listing that matches two searches can appear in both digests.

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
- Update filter criteria to use a data transfer objects. This will provide immutability and additional verification to ensure consistent filtering throughout the app
- Add stress testing of the saved searches and digest emails across multiple users and large datasets to ensure scalability.
- Consider other options like Redis and ElasticSearch for searchable listings and queue management

## 
