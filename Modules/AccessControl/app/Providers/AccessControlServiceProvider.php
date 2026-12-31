<?php

namespace Modules\AccessControl\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class AccessControlServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'AccessControl';

    protected string $nameLower = 'accesscontrol';

    protected array $providers = [];

    public function boot(): void
    {
        parent::boot();

        $this->loadRoutesFrom(module_path($this->name, 'routes/web.php'));
    }
}
