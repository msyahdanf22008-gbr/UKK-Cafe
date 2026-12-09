<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Menu extends Model
{
    protected $fillable = ['name', 'category', 'price', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function ingredients(): BelongsToMany
    {
        return $this->belongsToMany(Ingredient::class, 'menu_ingredients')->withPivot('quantity')->withTimestamps();
    }

    public function getCostAttribute(): float
    {
        return (float) $this->ingredients->sum(
            fn (Ingredient $ingredient) => (float) $ingredient->pivot->quantity * (float) $ingredient->price_per_unit
        );
    }

    public function getMarginAttribute(): float
    {
        return (float) $this->price - $this->cost;
    }

    public function canBeOrdered(int $portions = 1): bool
    {
        if (! $this->is_active || $this->ingredients->isEmpty()) {
            return false;
        }

        foreach ($this->ingredients as $ingredient) {
            if ((float) $ingredient->stock < (float) $ingredient->pivot->quantity * $portions) {
                return false;
            }
        }

        return true;
    }
}
