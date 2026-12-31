<?php

namespace Modules\Settings\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class SettingsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Settings';

    protected string $nameLower = 'settings';

    protected array $providers = [];

    public function boot(): void
    {
        parent::boot();

        $this->loadRoutesFrom(module_path($this->name, 'routes/web.php'));
    }
}
