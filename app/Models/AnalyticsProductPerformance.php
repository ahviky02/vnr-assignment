<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsProductPerformance extends Model
{
    use HasFactory;

    protected $table = 'analytics_product_performance';

    protected $fillable = [
        'date',
        'product_id',
        'category_id',
        'units_sold',
        'orders_count',
        'revenue',
        'cost_of_goods',
        'profit',
        'discount_given',
        'stock_level',
        'stock_out_count',
    ];

    protected $casts = [
        'date' => 'date',
        'revenue' => 'decimal:2',
        'cost_of_goods' => 'decimal:2',
        'profit' => 'decimal:2',
        'discount_given' => 'decimal:2',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('date', [$startDate, $endDate]);
    }

    public function scopeForProduct($query, $productId)
    {
        return $query->where('product_id', $productId);
    }

    public function scopeForCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }
}
