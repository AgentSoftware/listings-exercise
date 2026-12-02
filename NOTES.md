# Saved-search architecture notes

## Current decisions

- Saved searches belong to the current user through the existing demo authentication middleware. Reads, edits, and deletes use the user's saved-search relationship. The list is paginated, and deletion is a soft delete.
- Each search stores a name, filter criteria as JSON, and a daily, weekly, or monthly alert preference. JSON fits the existing optional filters and makes it straightforward to reopen a search using the listings page's query string. It also makes querying saved searches by individual criteria harder as the number of searches grows.
- The saved-search UI uses the existing Laravel, Inertia, and Vue stack. Searches use the same four filters as the listings page. Listing results combine the supplied filters, with exact property type and branch region, an inclusive maximum price, and an inclusive minimum bedroom count. Updates reuse the listing validation rules. Creation currently validates only the criteria array itself and should enforce the same rules.
- The schema stores `last_alert_sent_at` and `next_alert_at`. The model currently initializes `last_alert_sent_at` to the search creation time, even though no alert has been sent. The frequency and timestamps currently have no effect on delivery.

## Architectural suggestion for Listings

Follow the existing `SaveSearch` and `GetSavedSearches` pattern by extracting the live-listing query from `ListingController::index` into a `GetLiveListings` action when alert matching is added. The controller would pass validated filters to the action and render the Inertia response. The action and alert matcher could share the criteria rules so browsing and alerts agree on which listings match. This is a follow-up refactor tied to alert matching.

## Next steps

- Add filters for minimum price, number of bathrooms, and number of reception rooms. Use the same filter rules for listings and saved searches.
- Reuse the listing filter semantics when a listing goes live, persist matching alerts, and show them in a user-scoped view. For a first pass, I would skip backfill and use one alert per user and listing, with a database uniqueness constraint to handle retries and overlapping searches. The search creation time can serve as the backfill cutoff, leaving `last_alert_sent_at` to record actual delivery if delivery is added.
- Cover saved-search ownership and validation, matching and non-matching listings, and overlapping searches with feature tests. At higher volumes, scanning every saved search for each newly live listing would become expensive. Measure that cost before introducing indexed criteria or batching. Real email and queue operation can be deferred under the exercise brief.
