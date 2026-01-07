<?php

use App\Http\Controllers\PixelStreamingController;
use App\Http\Controllers\StreamProxyController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()),
    ]);
})->name('home');

Route::get('dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// Pixel Streaming Routes
Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('pixel-streaming')->group(function () {
        Route::get('/', [PixelStreamingController::class, 'index'])->name('pixel-streaming.index');
        Route::post('/start', [PixelStreamingController::class, 'start'])->name('pixel-streaming.start');
        Route::post('/stop', [PixelStreamingController::class, 'stop'])->name('pixel-streaming.stop');
        Route::post('/heartbeat', [PixelStreamingController::class, 'heartbeat'])->name('pixel-streaming.heartbeat');
        Route::get('/status', [PixelStreamingController::class, 'status'])->name('pixel-streaming.status');
        Route::get('/admin', [PixelStreamingController::class, 'admin'])->name('pixel-streaming.admin');
    });

    // Stream proxy routes - serve pixel streaming player with correct WebSocket URL
    Route::get('/stream/{port}', [StreamProxyController::class, 'player'])->name('stream.player');
    Route::get('/stream/{port}/{path}', [StreamProxyController::class, 'asset'])
        ->where('path', '.*')
        ->name('stream.asset');
});

require __DIR__.'/settings.php';
