<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CafeOrder extends Model
{
    protected $fillable = [
        'cashier_id', 'customer_id', 'table_number', 'payment_method', 'status',
        'subtotal', 'service_charge', 'tax', 'total',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CafeOrderItem::class);
    }

    public function ingredientUsages(): HasMany
    {
        return $this->hasMany(OrderIngredientUsage::class);
    }
}
