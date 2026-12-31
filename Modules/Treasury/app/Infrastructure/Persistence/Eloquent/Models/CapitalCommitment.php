<?php

declare(strict_types=1);

namespace Modules\Treasury\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;
use Modules\Settings\Infrastructure\Persistence\Eloquent\Models\Currency;

class CapitalCommitment extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $table = 'treasury_capital_commitments';

    protected $fillable = [
        'company_id',
        'partner_id',
        'currency_id',
        'title',
        'target_amount',
        'installment_amount',
        'frequency',
        'start_date',
        'due_date',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'installment_amount' => 'decimal:2',
            'start_date' => 'date',
            'due_date' => 'date',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(CapitalContribution::class, 'commitment_id');
    }
}
