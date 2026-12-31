<?php

namespace Modules\Treasury\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class TreasuryServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Treasury';

    protected string $nameLower = 'treasury';

    protected array $providers = [];

    public function boot(): void
    {
        parent::boot();

        $this->loadRoutesFrom(module_path($this->name, 'routes/web.php'));
    }
}
