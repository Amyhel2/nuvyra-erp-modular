<?php

declare(strict_types=1);

namespace Modules\Treasury\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObligationPayment extends Model
{
    use BelongsToCompany;

    protected $table = 'treasury_obligation_payments';

    protected $fillable = [
        'company_id',
        'obligation_id',
        'movement_id',
        'payment_date',
        'period_label',
        'amount',
        'reference',
        'notes',
        'status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(FinancialObligation::class, 'obligation_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'movement_id');
    }
}
