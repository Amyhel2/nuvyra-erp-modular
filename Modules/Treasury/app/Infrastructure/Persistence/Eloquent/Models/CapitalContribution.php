<?php

declare(strict_types=1);

namespace Modules\Treasury\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Infrastructure\Persistence\Eloquent\Models\Partner;

class CapitalContribution extends Model
{
    use BelongsToCompany;

    protected $table = 'treasury_capital_contributions';

    protected $fillable = [
        'company_id',
        'commitment_id',
        'partner_id',
        'movement_id',
        'contribution_date',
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
            'contribution_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(CapitalCommitment::class, 'commitment_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'movement_id');
    }
}
