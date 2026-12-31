<?php

declare(strict_types=1);

namespace Modules\Treasury\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

class TreasuryAccount extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $table = 'treasury_accounts';

    protected $fillable = [
        'company_id',
        'currency_id',
        'code',
        'name',
        'account_type',
        'bank_name',
        'account_number',
        'opening_balance',
        'is_default',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class, 'account_id');
    }
}
