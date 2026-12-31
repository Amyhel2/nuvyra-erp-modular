<?php

declare(strict_types=1);

namespace Modules\Treasury\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

class FinancialObligation extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $table = 'treasury_obligations';

    protected $fillable = [
        'company_id',
        'currency_id',
        'category_id',
        'creditor_name',
        'title',
        'obligation_type',
        'total_amount',
        'installment_amount',
        'due_day',
        'start_date',
        'end_date',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'installment_amount' => 'decimal:2',
            'due_day' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TreasuryCategory::class, 'category_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ObligationPayment::class, 'obligation_id');
    }
}
