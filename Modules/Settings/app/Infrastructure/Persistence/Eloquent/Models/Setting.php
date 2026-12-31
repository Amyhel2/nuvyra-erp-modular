<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'group',
        'key',
        'value',
        'type',
        'updated_by',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
