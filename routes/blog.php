<?php

use App\Http\Controllers\Blog\BlogAnalyticsController;
use App\Http\Controllers\Blog\BlogCommunityController;
use App\Http\Controllers\Blog\BlogController;
use App\Http\Controllers\Blog\BlogLocalMediaController;
use App\Http\Controllers\Blog\BlogSearchController;
use App\Http\Controllers\Blog\NewsletterSubscriptionController;
use App\Http\Controllers\Blog\NewsletterUnsubscribeController;
use App\Http\Controllers\Blog\SitemapController;
use Illuminate\Support\Facades\Route;

$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

/*
| Educación en Salud (antes /blog). Los nombres de ruta "blog.*" se conservan
| para no romper enlaces internos, CTA guardados ni el sitemap.
*/
Route::prefix('educacion-en-salud')->name('blog.')->group(function () use ($slug) {
    Route::get('/', [BlogController::class, 'index'])->name('index');
    Route::get('/articulos', [BlogController::class, 'articles'])->name('articles');
    Route::get('/temas', [BlogController::class, 'topics'])->name('topics');
    Route::get('/sugerencias', [BlogSearchController::class, 'suggestions'])
        ->middleware('throttle:health-education-search')
        ->name('search.suggestions');
    Route::post('/busquedas/clic', [BlogSearchController::class, 'trackClick'])
        ->middleware('throttle:health-education-search')
        ->name('search.click');
    Route::get('/media/{path}', BlogLocalMediaController::class)
        ->where('path', '[A-Za-z0-9/_.-]+')
        ->name('media.local');
    Route::post('/boletin', [NewsletterSubscriptionController::class, 'store'])
        ->middleware('throttle:health-education-newsletter')
        ->name('newsletter.subscribe');
    Route::get('/boletin/baja/{subscriber}', [NewsletterUnsubscribeController::class, 'show'])
        ->middleware('signed')
        ->name('newsletter.unsubscribe.show');
    Route::post('/boletin/baja/{subscriber}', [NewsletterUnsubscribeController::class, 'confirm'])
        ->middleware('signed')
        ->name('newsletter.unsubscribe.confirm');
    Route::post('/boletin/reactivar/{subscriber}', [NewsletterUnsubscribeController::class, 'resubscribe'])
        ->middleware('signed')
        ->name('newsletter.resubscribe');
    Route::get('/categoria/{slug}', [BlogController::class, 'category'])->where('slug', $slug)->name('category');
    Route::get('/autor/{slug}', [BlogController::class, 'author'])->where('slug', $slug)->name('author');
    Route::post('/{slug}/eventos', [BlogAnalyticsController::class, 'store'])
        ->where('slug', $slug)
        ->middleware('throttle:health-education-analytics')
        ->name('articles.events.store');
    Route::post('/{slug}/reacciones', [BlogCommunityController::class, 'toggleReaction'])
        ->where('slug', $slug)
        ->middleware('throttle:health-education-reactions')
        ->name('articles.reactions.toggle');
    Route::post('/{slug}/comentarios', [BlogCommunityController::class, 'storeComment'])
        ->where('slug', $slug)
        ->middleware('throttle:health-education-comments')
        ->name('articles.comments.store');
    Route::get('/{slug}', [BlogController::class, 'show'])->where('slug', $slug)->name('show');
});

// URLs anteriores del blog: redirección permanente al nuevo módulo.
Route::get('/blog', fn () => redirect('/educacion-en-salud', 301))->name('blog.legacy.index');
Route::get('/blog/{path}', fn (string $path) => redirect('/educacion-en-salud/'.$path, 301))
    ->where('path', '[a-z0-9/-]+')
    ->name('blog.legacy.path');
