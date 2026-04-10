<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnalyticsDailyAggregate extends Model
{
    use HasFactory;

    protected $table = 'analytics_daily_aggregates';

    protected $fillable = [
        'date',
        'total_orders',
        'total_order_items',
        'total_revenue',
        'total_subtotal',
        'total_tax',
        'total_discount',
        'total_shipping',
        'average_order_value',
        'total_payments',
        'successful_payments',
        'failed_payments',
        'total_processing_fees',
        'new_customers',
        'returning_customers',
        'unique_customer_orders',
        'products_sold',
        'total_cost_of_goods',
        'gross_profit',
        'conversion_rate',
    ];

    protected $casts = [
        'date' => 'date',
        'total_revenue' => 'decimal:2',
        'total_subtotal' => 'decimal:2',
        'total_tax' => 'decimal:2',
        'total_discount' => 'decimal:2',
        'total_shipping' => 'decimal:2',
        'average_order_value' => 'decimal:2',
        'total_payments' => 'decimal:2',
        'total_processing_fees' => 'decimal:2',
        'total_cost_of_goods' => 'decimal:2',
        'gross_profit' => 'decimal:2',
        'conversion_rate' => 'decimal:4',
    ];

    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('date', [$startDate, $endDate]);
    }

    public function scopeForDate($query, $date)
    {
        return $query->where('date', $date);
    }
}
