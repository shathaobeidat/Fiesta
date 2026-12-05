<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
|--------------------------------------------------------------------------
| Fiesta Admin pages
|--------------------------------------------------------------------------
| The admin is part of the React app (rebuilt 2026-12-05) at FRONTEND_URL/admin/...
| with its own separate login page. Old Laravel admin URLs forward there so links and
| bookmarks keep working. All admin data still comes only from /api/admin, which
| requires an active admin session (auth:sanctum + admin middleware).
*/

$toReact = fn (string $path) => redirect()->away(config('fiesta.frontend_url').'/admin/'.$path);

Route::get('/admin', fn () => $toReact('dashboard'));
Route::get('/admin/login', fn () => $toReact('login'))->name('login');
Route::get('/admin/{page}', fn (string $page) => $toReact($page))
    ->where('page', 'dashboard|customers|vendors|services|catalog|orders|payments|finance|reviews|settings');
