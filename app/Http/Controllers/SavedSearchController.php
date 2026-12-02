<?php

namespace App\Http\Controllers;

use App\Enums\AlertFrequency;
use App\Http\Actions\GetSavedSearches;
use App\Http\Actions\SaveSearch;
use App\Http\Requests\StoreSavedSeachRequest;
use App\Http\Resources\SavedSearchResource;
use App\Models\User;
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
        ]);
    }

    public function store(StoreSavedSeachRequest $request, SaveSearch $saveSearch): SavedSearchResource
    {
        $user = auth()->user() ?? $request->user();
        abort_unless($user instanceof User, 404);

        $data = $request->validated();
        $frequency = AlertFrequency::from($data['alert_frequency'] ?? AlertFrequency::Daily->value);
        $savedSearch = $saveSearch($user, $data['name'], $data['criteria'], $frequency);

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

    public function update(): void
    {
        abort_unless((auth()->user() ?? request()->user()) !== null, 404);

        // ACTION CLASS to UPDATE the Saved Search provided

        // RETURN EITHER SAVED SEARCH OR ERROR CODE
    }

    public function destroy(): void
    {
        abort_unless((auth()->user() ?? request()->user()) !== null, 404);

    }
}
