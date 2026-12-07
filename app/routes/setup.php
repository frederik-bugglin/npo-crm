<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
 * Runs migrations and seeding from the browser, as a shared host without shell
 * access requires. Protected by SETUP_TOKEN; disabled when the token is empty.
 */
Route::get('_setup', function (Request $request) {
    $token = (string) config('app.setup_token');
    abort_if($token === '' || ! hash_equals($token, (string) $request->query('token')), 404);

    $schritte = [];
    $frisch = $request->boolean('fresh') && config('app.setup_fresh');
    Artisan::call($frisch ? 'migrate:fresh' : 'migrate', ['--force' => true]);
    $schritte[] = trim(Artisan::output());

    if ($request->boolean('seed')) {
        Artisan::call('db:seed', ['--force' => true]);
        $schritte[] = trim(Artisan::output());
    }

    return response(implode("\n\n", $schritte), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
});
