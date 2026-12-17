<?php

use App\Http\Controllers\Administration\EmployeeController;
use App\Http\Controllers\Administration\OrganizationSettingsController;
use App\Http\Controllers\Administration\TeamController;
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
    Route::pattern('employee', '[0-9]+');
    Route::pattern('team', '[0-9]+');

    Route::prefix('administration')->name('administration.')->can('view-administration')->group(function () {
        Route::get('/', [WorkspaceController::class, 'administration'])->name('workspace');

        Route::resource('employees', EmployeeController::class)
            ->only(['index', 'create', 'store', 'show', 'update']);
        Route::resource('teams', TeamController::class)
            ->only(['index', 'create', 'store', 'show', 'update']);

        Route::get('settings', [OrganizationSettingsController::class, 'show'])->name('settings.show');
        Route::patch('settings', [OrganizationSettingsController::class, 'update'])->name('settings.update');

        Route::prefix('catalog/{catalog}')->name('catalog.')->whereIn('catalog', ['positions', 'locations', 'contract-types'])->group(function () {
            Route::get('/', [OrganizationSettingsController::class, 'catalog'])->name('index');
            Route::post('/', [OrganizationSettingsController::class, 'storeEntry'])->name('store');
            Route::patch('{entry}', [OrganizationSettingsController::class, 'updateEntry'])->whereNumber('entry')->name('update');
        });
    });
});

require __DIR__.'/settings.php';
