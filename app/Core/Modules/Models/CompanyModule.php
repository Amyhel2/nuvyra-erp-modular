<?php

declare(strict_types=1);

namespace App\Core\Modules\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;

class CompanyModule extends Model
{
    protected $fillable = [
        'company_id',
        'module_id',
        'status',
        'source',
        'enabled_at',
        'expires_at',
        'enabled_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'enabled_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function enabledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enabled_by');
    }
}
