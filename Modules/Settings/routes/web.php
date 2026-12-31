<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'module:settings'])
    ->prefix('settings')
    ->name('settings.')
    ->group(function (): void {
        Route::livewire('/modules', 'settings::modules.index')
            ->middleware('can:settings.modules.manage')
            ->name('modules.index');

        Route::livewire('/currencies', 'settings::currencies.index')
            ->middleware('can:settings.currencies.view')
            ->name('currencies.index');

        Route::livewire('/audit', 'settings::audit.index')
            ->middleware('can:settings.audit.view')
            ->name('audit.index');
    });
