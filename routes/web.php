<?php

use App\Http\Controllers\PhotoCollectionController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('home/images/{slot}', [SiteController::class, 'homeImage'])->name('home.image');
Route::get('about', [SiteController::class, 'about'])->name('aboutme');
Route::get('about/image', [SiteController::class, 'aboutImage'])->name('about.image');
Route::get('portfolio', [PhotoCollectionController::class, 'index'])->name('portfolio.index');
Route::scopeBindings()->group(function () {
    Route::get('categories/{category:slug}', [PhotoCollectionController::class, 'category'])->name('categories.show');
    Route::get('categories/{category:slug}/{photoCollection:slug}', [PhotoCollectionController::class, 'show'])->name('portfolio.show');
    Route::get('categories/{category:slug}/{photoCollection:slug}/photo/{photo}', [PhotoController::class, 'showPublished'])->name('portfolio.photos.show');
    Route::get('categories/{category:slug}/{photoCollection:slug}/photo/{photo}/thumbnail', [PhotoController::class, 'showPublishedThumbnail'])->name('portfolio.photos.thumbnail');
});

Route::middleware(['auth'])->prefix('admin')->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('categories', 'pages::categories')->name('categories.index');
    Route::scopeBindings()->group(function () {
        Route::livewire('categories/{category:slug}/collections', 'pages::photo-collections')->name('photo-collections.index');
        Route::livewire('categories/{category:slug}/{photoCollection:slug}/photos', 'pages::photo-collection-photos')->name('photo-collections.photos');
        Route::get('categories/{category:slug}/{photoCollection:slug}/preview', [PhotoCollectionController::class, 'preview'])->name('photo-collections.preview');
    });
    Route::livewire('featured-photos', 'pages::featured-photos')->name('featured-photos.index');
    Route::livewire('home-images', 'pages::home-images')->name('home-images.edit');
    Route::get('photos/{photo}', [PhotoController::class, 'show'])->name('photos.show');
    Route::get('photos/{photo}/thumbnail', [PhotoController::class, 'showThumbnail'])->name('photos.thumbnail');
});

require __DIR__.'/settings.php';
