<?php

use App\Http\Controllers\Community\CommunityController;
use Illuminate\Support\Facades\Route;

$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::prefix('comunidad')->name('community.')->group(function () use ($slug) {
    Route::get('/', [CommunityController::class, 'index'])->name('index');
    Route::get('/eventos', [CommunityController::class, 'events'])->name('events.index');
    Route::get('/eventos/{slug}/calendario.ics', [CommunityController::class, 'downloadIcs'])
        ->where('slug', $slug)
        ->name('events.ics');
    Route::get('/eventos/{slug}', [CommunityController::class, 'showEvent'])
        ->where('slug', $slug)
        ->name('events.show');
    Route::get('/videos', [CommunityController::class, 'videos'])->name('videos.index');
});
