<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'product_sku',
        'quantity',
        'unit_price',
        'unit_cost',
        'discount_amount',
        'tax_amount',
        'total_price',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_price' => 'decimal:2',
        'quantity' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getProfitAttribute(): float
    {
        $cost = $this->unit_cost ?? 0;
        return ($this->unit_price - $cost) * $this->quantity;
    }

    public function getProfitMarginAttribute(): ?float
    {
        if ($this->unit_price == 0) {
            return null;
        }
        $cost = $this->unit_cost ?? 0;
        return (($this->unit_price - $cost) / $this->unit_price) * 100;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->total_price)) {
                $item->total_price = ($item->unit_price * $item->quantity) 
                    + $item->tax_amount 
                    - $item->discount_amount;
            }
        });
    }
}
