<?php

declare(strict_types=1);

namespace Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Company;
use Spatie\Permission\Models\Permission;

class UserDeniedPermission extends Model
{
    protected $table = 'user_denied_permissions';

    protected $fillable = [
        'company_id',
        'user_id',
        'permission_id',
        'created_by',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }
}
