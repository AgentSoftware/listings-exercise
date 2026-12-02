<?php

namespace App\Http\Controllers;

use App\Enums\AlertFrequency;
use App\Enums\PropertyType;
use App\Http\Actions\GetSavedSearches;
use App\Http\Actions\SaveSearch;
use App\Http\Requests\StoreSavedSeachRequest;
use App\Http\Requests\UpdateSavedSearchRequest;
use App\Http\Resources\SavedSearchResource;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SavedSearchController extends Controller
{
    public function index(GetSavedSearches $getSavedSearches): Response
    {
        $user = auth()->user() ?? request()->user();
        abort_unless($user instanceof User, 404);

        $savedSearches = $getSavedSearches($user);

        return Inertia::render('Search/Index', [
            'savedSearches' => SavedSearchResource::collection($savedSearches),
            'propertyTypes' => PropertyType::options(),
            'regions' => Branch::query()->distinct()->orderBy('region')->pluck('region'),
            'alertFrequencies' => AlertFrequency::options(),
            'updateSearchUrl' => route('search.update', absolute: false),
        ]);
    }

    public function store(StoreSavedSeachRequest $request, SaveSearch $saveSearch): SavedSearchResource
    {
        $user = auth()->user() ?? $request->user();
        abort_unless($user instanceof User, 404);

        $data = $request->validated();
        $frequency = AlertFrequency::from($data['alert_frequency'] ?? AlertFrequency::Daily->value);
        try {
            $savedSearch = $saveSearch($user, $data['name'], $data['criteria'], $frequency);
        } catch (QueryException $exception) {
            report($exception);
            abort(500, 'Could not save the search. Please try again.');
        }

        abort_unless($savedSearch->wasRecentlyCreated, 500, 'Could not save the search. Please try again.');

        return new SavedSearchResource($savedSearch);
    }

    public function show(string $savedSearch): void
    {
        abort(501);
    }

    public function edit(string $savedSearch): void
    {
        abort(501);
    }

    public function update(UpdateSavedSearchRequest $request): RedirectResponse
    {
        $user = auth()->user() ?? $request->user();
        abort_unless($user instanceof User, 404);

        $data = $request->validated();

        try {
            $search = $user->savedSearches()->findOrFail($data['id'])->fill([
                'criteria' => $data['criteria'],
                'alert_frequency' => AlertFrequency::from($data['alert_frequency']),
            ]);
            if ($search->isDirty('criteria')) {
                $search->alerts_available = false;
                $search->last_checked_at = null;
            }

            $today = today('Europe/London');
            if ($search->isDirty('alert_frequency')) {
                $nextDue = $today->modify($search->alert_frequency->dateModifier());
                $search->next_alert_at = Carbon::parse($nextDue->toDateString());
            } elseif ($search->isDirty('alerts_available') && $search->next_alert_at !== null
                && $search->next_alert_at->toDateString() <= $today->toDateString()) {
                // The old job will skip this search, so make it eligible for the next nightly check.
                $search->next_alert_at = Carbon::parse($today->addDay()->toDateString());
            }

            $updated = $search->save();
        } catch (QueryException $exception) {
            report($exception);
            abort(500, 'Could not update the search. Please try again.');
        }

        abort_unless($updated, 500, 'Could not update the search. Please try again.');

        return back(303, fallback: route('search.index'));
    }

    public function destroy(string $savedSearch): RedirectResponse
    {
        $user = auth()->user() ?? request()->user();
        abort_unless($user instanceof User, 404);

        $user->savedSearches()->findOrFail($savedSearch)->delete();

        return redirect()->route('search.index', status: 303);
    }
}
