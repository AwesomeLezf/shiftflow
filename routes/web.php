<?php

use App\Http\Controllers\LanguagePreferenceController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::post('language', [LanguagePreferenceController::class, 'update'])->name('language.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'personal'])->name('dashboard');
    Route::get('team', [WorkspaceController::class, 'team'])
        ->can('view-team-workspace')
        ->name('team.workspace');
    Route::get('administration', [WorkspaceController::class, 'administration'])
        ->can('view-administration')
        ->name('administration.workspace');
});

require __DIR__.'/settings.php';
