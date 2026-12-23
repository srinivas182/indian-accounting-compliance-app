<?php

declare(strict_types=1);

use App\Modules\Companies\Http\ChooseCompany;
use App\Modules\Companies\Http\SetupController;
use App\Modules\Companies\Http\ShowCompanyHome;
use App\Modules\Identity\Http\SignInController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->controller(SignInController::class)->group(function (): void {
    Route::get('/', 'show')->name('sign-in');
    Route::post('/sign-in', 'send');
    Route::get('/sign-in/code', 'showCode')->name('sign-in.code');
    Route::post('/sign-in/code', 'check')->middleware('throttle:30,1');
    Route::post('/sign-in/resend', 'resend')->name('sign-in.resend');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/sign-out', [SignInController::class, 'out'])->name('sign-out');
    Route::get('/home', ChooseCompany::class)->name('home');

    Route::controller(SetupController::class)->group(function (): void {
        Route::get('/start', 'show')->name('setup');
        Route::post('/start', 'save');
        Route::post('/start/gst', 'checkGst')->middleware('throttle:20,1');
        Route::post('/start/clear', 'clear');
    });
});

Route::middleware(['auth', 'company'])->prefix('c/{company}')->group(function (): void {
    Route::get('/', ShowCompanyHome::class)->name('company.home');

    Route::middleware('may:manage_company')->controller(SetupController::class)->group(function (): void {
        Route::get('/setup/sells', 'showSells')->name('setup.sells');
        Route::post('/setup/sells', 'saveSells');
    });
});

// The parts every screen is made from. Only for people building the app.
if (! app()->isProduction()) {
    Route::get('/design-kit', fn () => Inertia::render('design-kit'))->name('design-kit');
}
