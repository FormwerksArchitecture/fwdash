<?php

use App\Enums\Permission;
use App\Livewire\Management\People;
use App\Livewire\Management\ProjectTeams;
use App\Livewire\Management\TimeOff;
use App\Livewire\Management\Timesheets;
use App\Livewire\Projects\ProjectRoles;
use Illuminate\Support\Facades\Route;

// Loaded inside the authenticated group in routes/web.php. One sidebar item;
// each page is a tab along the top (resources/views/livewire/management/tabs).

Route::prefix('management')->name('management.')->group(function () {
    Route::get('/', fn () => to_route('management.people'))
        ->middleware('can:'.Permission::EditTeam->value)
        ->name('index');

    Route::middleware('can:'.Permission::EditTeam->value)->group(function () {
        Route::get('people', People::class)->name('people');
        Route::get('project-teams', ProjectTeams::class)->name('teams');
        Route::get('leads-and-pms', ProjectRoles::class)->name('leads');
    });

    Route::middleware('can:'.Permission::ViewAllTimesheets->value)->group(function () {
        Route::get('timesheets', Timesheets::class)->name('timesheets');
        Route::get('time-off', TimeOff::class)->name('time-off');
    });
});
