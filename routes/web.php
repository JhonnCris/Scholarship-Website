<?php

use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

if (app()->environment('staging')) {
    require __DIR__.'/accounts.php';
    Route::controller(CatalogController::class)->group(function () {
        Route::get('/', 'browse')->name('home');
        Route::get('/search', 'browse')->name('search');
        Route::get('/scholarships/{slug}', 'details')->name('details');
        Route::post('/leave/{slug}/{purpose}/{id}', 'leave')->whereIn('purpose', ['application', 'source', 'contact'])->whereNumber('id')->middleware('throttle:30,1,leave')->name('leave');
    });
}
