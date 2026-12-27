<?php

use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

if (app()->environment('local', 'testing', 'staging', 'production')) {
    require __DIR__.'/accounts.php';
    Route::controller(CatalogController::class)->group(function () {
        Route::get('/', 'browse')->name('home');
        Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
        Route::get('/search', 'browse')->name('search');
        Route::get('/scholarships/{slug}', 'details')->name('details');
        Route::post('/leave/{slug}/{purpose}/{id}', 'leave')->whereIn('purpose', ['application', 'source', 'contact'])->whereNumber('id')->middleware('throttle:30,1,leave')->name('leave');
    });
}

if (app()->environment('local', 'testing')) {
    Route::view('/preview/components', 'welcome');
    Route::get('/preview/{layout}/{section?}', function (string $layout, ?string $section = null) {
        $admin = $layout === 'admin';
        $icons = $admin ? [
            'Overview' => 'house', 'Automated discovery' => 'compass', 'Verification queue' => 'seal-check',
            'Scholarships' => 'graduation-cap', 'Trusted sources' => 'arrow-square-out',
            'Collection activity' => 'clipboard-text', 'Accounts' => 'user-circle', 'Operations' => 'list-checks',
        ] : [
            'Home' => 'house', 'Explore' => 'compass', 'Saved' => 'bookmark-simple',
            'Profile' => 'user-circle',
        ];
        $active = $section ?? array_key_first($icons);
        abort_unless(isset($icons[$active]), 404);
        $items = [];
        foreach ($icons as $name => $icon) {
            $items[$name] = [$icon, route('preview', [$layout, $name])];
        }

        return view('shell-preview', compact('active', 'items', 'admin'));
    })->whereIn('layout', ['student', 'admin'])->name('preview');
}

if (app()->environment('testing') && getenv('ISKO_BROWSER_TEST') === '1') {
    abort_unless(config('mail.default') === 'array' && config('database.connections.pgsql.database') === 'iskolink_test', 500);
    require base_path('tests/Browser/mailbox.php');
}
