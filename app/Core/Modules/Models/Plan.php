<?php

declare(strict_types=1);

namespace App\Core\Modules\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

class Plan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'monthly_price',
        'annual_price',
        'currency_code',
        'max_users',
        'max_companies',
        'max_branches',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'annual_price' => 'decimal:2',
            'max_users' => 'integer',
            'max_companies' => 'integer',
            'max_branches' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class, 'plan_modules')->withTimestamps();
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }
}
