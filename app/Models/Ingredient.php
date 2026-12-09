<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ingredient extends Model
{
    protected $fillable = ['name', 'base_unit', 'stock', 'minimum_stock', 'price_per_unit', 'price_updated_at'];

    protected function casts(): array
    {
        return [
            'stock' => 'decimal:3',
            'minimum_stock' => 'decimal:3',
            'price_per_unit' => 'decimal:2',
            'price_updated_at' => 'datetime',
        ];
    }

    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'menu_ingredients')->withPivot('quantity')->withTimestamps();
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(StockPurchase::class);
    }
}
