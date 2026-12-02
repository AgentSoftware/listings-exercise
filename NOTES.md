# Saved-search architecture notes

## Current decisions

- Saved searches belong to the current user through the existing demo authentication middleware. Reads, edits, and deletes use the user's saved-search relationship. The list is paginated, and deletion is a soft delete.
- Each search stores a name, filter criteria as JSON, and a daily, weekly, or monthly alert preference. JSON fits the existing optional filters and makes it straightforward to reopen a search using the listings page's query string. It also makes querying saved searches by individual criteria harder as the number of searches grows.
- The saved-search UI uses the existing Laravel, Inertia, and Vue stack. Searches use the same four filters as the listings page. Listing results combine the supplied filters, with exact property type and branch region, an inclusive maximum price, and an inclusive minimum bedroom count. Updates reuse the listing validation rules. Creation currently validates only the criteria array itself and should enforce the same rules.
- The schema stores `last_alert_sent_at` as the digest cutoff and `next_alert_at` as the next due date. A new search uses its creation time as the initial cutoff.

## Architectural decision for digest delivery

Use Laravel's scheduler to queue saved-search digests daily at 03:00 Europe/London. Each search's frequency determines its next due date. Sending through a queue keeps mail delivery out of the scheduled command and lets a supervised worker process the jobs separately.

The nightly task initializes missing send dates, detects changes for searches due that day, and queues their digests. The digest jobs clear the pending flag and update send dates. On a Unix host, add the Laravel scheduler to the application's crontab and run `php artisan queue:work` under a process supervisor.

```cron
* * * * * cd /path/to/listings-exercise && php artisan schedule:run
```

Set `MAIL_MAILER` and the mail transport credentials to deliver email. The local `log` mailer writes messages to the application log.

## Architectural suggestion for Listings

Follow the existing `SaveSearch` and `GetSavedSearches` pattern by extracting the live-listing query from `ListingController::index` into a `GetLiveListings` action when alert matching is added. The controller would pass validated filters to the action and render the Inertia response. The action and alert matcher could share the criteria rules so browsing and alerts agree on which listings match. This is a follow-up refactor tied to alert matching.

## Next steps

- Add filters for minimum price, number of bathrooms, and number of reception rooms. Use the same filter rules for listings and saved searches.
- Reuse the listing filter semantics when a listing goes live, persist matching alerts, and show them in a user-scoped view. For a first pass, I would skip backfill and use one alert per user and listing, with a database uniqueness constraint to handle retries and overlapping searches. The search creation time can serve as the backfill cutoff, leaving `last_alert_sent_at` to record actual delivery if delivery is added.
- Cover saved-search ownership and validation, matching and non-matching listings, and overlapping searches with feature tests. At higher volumes, scanning every saved search for each newly live listing would become expensive. Measure that cost before introducing indexed criteria or batching. Real email and queue operation can be deferred under the exercise brief.
