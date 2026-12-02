<?php

use App\Http\Controllers\ListingController;
use App\Http\Controllers\SavedSearchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ListingController::class, 'index'])->name('listings.index');
Route::get('/listings/{listing}', [ListingController::class, 'show'])->name('listings.show');

Route::controller(SavedSearchController::class)->name('search.')->group(function () {
    Route::get('/my_searches', 'index')->name('index');
    Route::post('/search/save', 'store')->name('save');
    Route::match(['put', 'patch'], '/search/update', 'update')->name('update');
    Route::delete('/search/delete/{savedSearch}', 'destroy')->whereNumber('savedSearch')->name('delete');
});
