<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'description',
    'category',
    'price_amount',
    'currency',
    'billing_cycle',
    'entitlement_key',
    'entitlement_increment',
    'is_quantifiable',
    'status',
    'is_active',
])]
class AddOn extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_amount' => 'integer',
            'entitlement_increment' => 'integer',
            'is_quantifiable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CompanyAddOn, $this>
     */
    public function companyAddOns(): HasMany
    {
        return $this->hasMany(CompanyAddOn::class);
    }
}
