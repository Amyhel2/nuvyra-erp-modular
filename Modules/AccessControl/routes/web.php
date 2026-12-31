<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'module:access_control'])
    ->prefix('access-control')
    ->name('access_control.')
    ->group(function (): void {
        Route::livewire('/people', 'accesscontrol::people.index')
            ->middleware('can:access_control.people.view')
            ->name('people.index');

        Route::livewire('/users', 'accesscontrol::users.index')
            ->middleware('can:access_control.users.view')
            ->name('users.index');

        Route::livewire('/roles', 'accesscontrol::roles.index')
            ->middleware('can:access_control.roles.view')
            ->name('roles.index');
    });
