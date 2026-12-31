<?php

namespace Modules\Organization\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class OrganizationServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Organization';

    protected string $nameLower = 'organization';

    protected array $providers = [];

    public function boot(): void
    {
        parent::boot();

        $this->loadRoutesFrom(module_path($this->name, 'routes/web.php'));
    }
}
