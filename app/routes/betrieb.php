<?php

use App\Http\Controllers\Betrieb\InstallationController;
use App\Support\Aktualisierung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
 * Cron as a web address, for hosting panels that schedule URL calls instead of commands.
 * Runs the same tasks as "php artisan schedule:run". Disabled while CRON_TOKEN is empty.
 */
Route::get('cron/{token}', function (Request $request, string $token) {
    $soll = (string) config('app.cron_token');
    abort_if($soll === '' || ! hash_equals($soll, $token), 404);

    // Tasks of the new files would fail on the old database.
    if (app(Aktualisierung::class)->noetig()) {
        return response('Update ausstehend', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    Artisan::call('schedule:run');

    return response(trim(Artisan::output()) ?: 'ok', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->middleware('throttle:10,1');

Route::get('installieren', [InstallationController::class, 'show']);
Route::post('installieren', [InstallationController::class, 'store']);
