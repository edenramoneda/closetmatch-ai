<?php

use App\Enums\AnalysisStatus;
use App\Http\Controllers\WardrobeItemImageController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return view('dashboard', [
            'wardrobeCount' => $user->wardrobeItems()->count(),
            'analyzedCount' => $user->wardrobeItems()->where('analysis_status', AnalysisStatus::Completed)->count(),
            'savedCount' => $user->outfits()->where('is_saved', true)->count(),
            'latestOutfit' => $user->outfits()->with('wardrobeItems')->latest('id')->first(),
        ]);
    })->name('dashboard');

    Route::livewire('wardrobe', 'pages::wardrobe')->name('wardrobe');
    Route::livewire('outfits', 'pages::outfits')->name('outfits');
    Route::livewire('outfits/saved', 'pages::saved-outfits')->name('outfits.saved');

    Route::get('wardrobe-items/{wardrobeItem}/image', WardrobeItemImageController::class)
        ->whereNumber('wardrobeItem')
        ->name('wardrobe-items.image');
});

require __DIR__.'/settings.php';
