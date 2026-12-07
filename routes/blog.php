<?php

use App\Http\Controllers\Blog\BlogController;
use App\Http\Controllers\Blog\SitemapController;
use Illuminate\Support\Facades\Route;

$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::prefix('blog')->name('blog.')->group(function () use ($slug) {
    Route::get('/', [BlogController::class, 'index'])->name('index');
    Route::get('/categoria/{slug}', [BlogController::class, 'category'])->where('slug', $slug)->name('category');
    Route::get('/autor/{slug}', [BlogController::class, 'author'])->where('slug', $slug)->name('author');
    Route::get('/{slug}', [BlogController::class, 'show'])->where('slug', $slug)->name('show');
});
