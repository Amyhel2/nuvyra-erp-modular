<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'module:treasury'])
    ->prefix('treasury')
    ->name('treasury.')
    ->group(function (): void {
        Route::livewire('/movements', 'treasury::movements.index')
            ->middleware('can:treasury.movements.view')
            ->name('movements.index');

        Route::livewire('/contributions', 'treasury::contributions.index')
            ->middleware('can:treasury.contributions.view')
            ->name('contributions.index');

        Route::livewire('/obligations', 'treasury::obligations.index')
            ->middleware('can:treasury.obligations.view')
            ->name('obligations.index');

        Route::livewire('/accounts', 'treasury::accounts.index')
            ->middleware('can:treasury.accounts.view')
            ->name('accounts.index');
    });
