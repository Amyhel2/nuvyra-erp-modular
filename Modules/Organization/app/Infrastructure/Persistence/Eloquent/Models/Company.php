<?php

declare(strict_types=1);

namespace Modules\Organization\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Modules\Models\CompanyModule;
use App\Core\Modules\Models\Module;
use App\Core\Modules\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

class Company extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'legal_name',
        'trade_name',
        'tax_id_type',
        'tax_id',
        'legal_nature',
        'economic_activity',
        'email',
        'phone',
        'website',
        'country_code',
        'state_region',
        'city',
        'address',
        'base_currency_id',
        'plan_id',
        'timezone',
        'logo_path',
        'status',
        'trial_ends_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
        ];
    }

    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->withPivot(['is_default', 'is_active'])
            ->withTimestamps();
    }

    public function companyModules(): HasMany
    {
        return $this->hasMany(CompanyModule::class);
    }

    public function enabledModules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class, 'company_modules')
            ->withPivot(['status', 'source', 'enabled_at', 'expires_at', 'enabled_by', 'notes'])
            ->wherePivot('status', 'active')
            ->withTimestamps();
    }
}
