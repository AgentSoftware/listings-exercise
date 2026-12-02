<?php

namespace App\Http\Actions;

use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetSavedSearches
{
    /**
     * @return LengthAwarePaginator<int, SavedSearch>
     */
    public function __invoke(User $user): LengthAwarePaginator
    {
        return $user->savedSearches()
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(24);
    }
}
