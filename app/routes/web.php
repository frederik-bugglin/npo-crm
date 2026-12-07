<?php

use App\Http\Controllers\KontaktController;
use App\Http\Controllers\ProtokollController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// No public start page: the CRM holds personal data, so everything sits behind the login.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');

    Route::get('kontakte', [KontaktController::class, 'index'])->name('kontakte.index');
    Route::middleware('can:bearbeiten')->group(function () {
        Route::get('kontakte/create', [KontaktController::class, 'create'])->name('kontakte.create');
        Route::post('kontakte', [KontaktController::class, 'store'])->name('kontakte.store');
        Route::put('kontakte/{kontakt}', [KontaktController::class, 'update'])->name('kontakte.update');
        Route::delete('kontakte/{kontakt}', [KontaktController::class, 'destroy'])->name('kontakte.destroy');
    });
    // Read-only roles open the same form without saving.
    Route::get('kontakte/{kontakt}/edit', [KontaktController::class, 'edit'])->name('kontakte.edit');

    Route::get('protokoll', [ProtokollController::class, 'index'])->middleware('can:verwalten')->name('protokoll.index');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
