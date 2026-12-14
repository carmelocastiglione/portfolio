<?php

use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PortfolioController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PortfolioController::class, 'home'])->name('home');
Route::get('home/images/{slot}', [PortfolioController::class, 'homeImage'])->name('home.image');
Route::permanentRedirect('about', 'aboutme');
Route::get('aboutme', [PortfolioController::class, 'about'])->name('aboutme');
Route::get('about/image', [PortfolioController::class, 'aboutImage'])->name('about.image');
Route::get('portfolio', [PortfolioController::class, 'index'])->name('portfolio.index');
Route::get('portfolio/shootings/{shooting}', [PortfolioController::class, 'show'])->name('portfolio.show');
Route::get('portfolio/photos/{photo}', [PhotoController::class, 'showPublished'])->name('portfolio.photos.show');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('shootings', 'pages::shootings')->name('shootings.index');
    Route::livewire('shootings/{shooting}/photos', 'pages::shooting-photos')->name('shootings.photos');
    Route::get('shootings/{shooting}/preview', [PortfolioController::class, 'preview'])->name('shootings.preview');
    Route::livewire('featured-photos', 'pages::featured-photos')->name('featured-photos.index');
    Route::livewire('home-images', 'pages::home-images')->name('home-images.edit');
    Route::get('photos/{photo}', [PhotoController::class, 'show'])->name('photos.show');
});

require __DIR__.'/settings.php';
