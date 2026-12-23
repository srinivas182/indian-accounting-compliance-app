<?php

declare(strict_types=1);

use App\Modules\Companies\Http\ShowCompanyHome;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('welcome'))->name('welcome');

Route::middleware(['auth', 'company'])->prefix('c/{company}')->group(function (): void {
    Route::get('/', ShowCompanyHome::class)->name('company.home');
});

// The parts every screen is made from. Only for people building the app.
if (! app()->isProduction()) {
    Route::get('/design-kit', fn () => Inertia::render('design-kit'))->name('design-kit');
}
