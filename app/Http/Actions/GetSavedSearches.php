<?php

namespace App\Http\Actions;

use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;

class GetSavedSearches
{
    /**
     * @return Paginator<int, SavedSearch>
     */
    public function __invoke(User $user): Paginator
    {
        return $user->savedSearches()
            ->latest('created_at')
            ->orderByDesc('id')
            ->simplePaginate(24);
    }
}
