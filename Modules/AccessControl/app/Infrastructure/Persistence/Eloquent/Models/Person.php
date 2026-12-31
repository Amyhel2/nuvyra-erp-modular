<?php

declare(strict_types=1);

namespace Modules\AccessControl\Infrastructure\Persistence\Eloquent\Models;

use App\Core\Tenancy\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Person extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    protected $table = 'people';

    protected $fillable = [
        'company_id',
        'first_name',
        'last_name',
        'document_type',
        'document_number',
        'document_extension',
        'email',
        'phone',
        'mobile',
        'address',
        'birth_date',
        'photo_path',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }
}
