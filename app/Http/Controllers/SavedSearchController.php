<?php

namespace App\Http\Controllers;

use App\Enums\AlertFrequency;
use App\Enums\PropertyType;
use App\Http\Actions\GetSavedSearches;
use App\Http\Actions\SaveSearch;
use App\Http\Requests\StoreSavedSeachRequest;
use App\Http\Requests\UpdateSavedSearchRequest;
use App\Http\Resources\BranchResource;
use App\Http\Resources\SavedSearchResource;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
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
            'savedSearches' => SavedSearchResource::collection($savedSearches->isEmpty() ? collect() : $savedSearches),
            'propertyTypes' => PropertyType::options(),
            'branches' => BranchResource::collection(Branch::query()->orderBy('name')->get()),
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
            $updated = $user->savedSearches()->findOrFail($data['id'])->update([
                'criteria' => $data['criteria'],
                'alert_frequency' => AlertFrequency::from($data['alert_frequency']),
            ]);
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
