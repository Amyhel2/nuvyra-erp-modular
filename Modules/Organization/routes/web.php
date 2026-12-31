<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'module:organization'])
    ->prefix('organization')
    ->name('organization.')
    ->group(function (): void {
        Route::livewire('/companies', 'organization::companies.index')
            ->middleware('can:organization.companies.view')
            ->name('companies.index');

        Route::livewire('/branches', 'organization::branches.index')
            ->middleware('can:organization.branches.view')
            ->name('branches.index');

        Route::livewire('/partners', 'organization::partners.index')
            ->middleware('can:organization.partners.view')
            ->name('partners.index');
    });
