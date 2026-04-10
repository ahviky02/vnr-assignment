<?php

namespace App\Services\Analytics;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Customer;
use App\Models\AnalyticsDailyAggregate;
use App\Models\AnalyticsProductPerformance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AggregationService
{
    /**
     * Aggregate daily metrics for a specific date
     */
    public function aggregateDailyMetrics(Carbon $date): AnalyticsDailyAggregate
    {
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay = $date->copy()->endOfDay();

        // Order metrics
        $orderMetrics = Order::whereBetween('ordered_at', [$startOfDay, $endOfDay])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('COUNT(DISTINCT customer_id) as unique_customer_orders'),
                DB::raw('SUM(total_amount) as total_revenue'),
                DB::raw('SUM(subtotal) as total_subtotal'),
                DB::raw('SUM(tax_amount) as total_tax'),
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw('SUM(shipping_cost) as total_shipping'),
                DB::raw('AVG(total_amount) as average_order_value')
            )
            ->first();

        // Order items count
        $orderItemsCount = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$startOfDay, $endOfDay])
            ->where('orders.status', '!=', 'cancelled')
            ->count();

        // Products sold
        $productsSold = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$startOfDay, $endOfDay])
            ->where('orders.status', '!=', 'cancelled')
            ->sum('order_items.quantity');

        // Cost of goods
        $costOfGoods = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$startOfDay, $endOfDay])
            ->where('orders.status', '!=', 'cancelled')
            ->sum(DB::raw('order_items.quantity * COALESCE(order_items.unit_cost, 0)'));

        // Payment metrics
        $paymentMetrics = Payment::whereBetween('paid_at', [$startOfDay, $endOfDay])
            ->select(
                DB::raw('SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END) as total_payments'),
                DB::raw('COUNT(CASE WHEN status = "completed" THEN 1 END) as successful_payments'),
                DB::raw('COUNT(CASE WHEN status = "failed" THEN 1 END) as failed_payments'),
                DB::raw('SUM(processing_fee) as total_processing_fees')
            )
            ->first();

        // Customer metrics
        $newCustomers = Customer::whereBetween('created_at', [$startOfDay, $endOfDay])->count();

        // Returning customers (customers who ordered today and have previous orders)
        $returningCustomers = Order::whereBetween('ordered_at', [$startOfDay, $endOfDay])
            ->where('status', '!=', 'cancelled')
            ->whereExists(function ($query) use ($startOfDay) {
                $query->select(DB::raw(1))
                    ->from('orders as o2')
                    ->whereColumn('o2.customer_id', 'orders.customer_id')
                    ->where('o2.ordered_at', '<', $startOfDay)
                    ->where('o2.status', '!=', 'cancelled');
            })
            ->distinct('customer_id')
            ->count('customer_id');

        // Calculate gross profit
        $grossProfit = ($orderMetrics->total_revenue ?? 0) - $costOfGoods;

        // Create or update the daily aggregate
        $aggregate = AnalyticsDailyAggregate::updateOrCreate(
            ['date' => $date->toDateString()],
            [
                'total_orders' => $orderMetrics->total_orders ?? 0,
                'total_order_items' => $orderItemsCount ?? 0,
                'total_revenue' => $orderMetrics->total_revenue ?? 0,
                'total_subtotal' => $orderMetrics->total_subtotal ?? 0,
                'total_tax' => $orderMetrics->total_tax ?? 0,
                'total_discount' => $orderMetrics->total_discount ?? 0,
                'total_shipping' => $orderMetrics->total_shipping ?? 0,
                'average_order_value' => $orderMetrics->average_order_value ?? 0,
                'total_payments' => $paymentMetrics->total_payments ?? 0,
                'successful_payments' => $paymentMetrics->successful_payments ?? 0,
                'failed_payments' => $paymentMetrics->failed_payments ?? 0,
                'total_processing_fees' => $paymentMetrics->total_processing_fees ?? 0,
                'new_customers' => $newCustomers,
                'returning_customers' => $returningCustomers,
                'unique_customer_orders' => $orderMetrics->unique_customer_orders ?? 0,
                'products_sold' => $productsSold ?? 0,
                'total_cost_of_goods' => $costOfGoods ?? 0,
                'gross_profit' => $grossProfit,
            ]
        );

        Log::info("Daily metrics aggregated for {$date->toDateString()}", ['aggregate_id' => $aggregate->id]);

        return $aggregate;
    }

    /**
     * Aggregate product performance for a specific date
     */
    public function aggregateProductPerformance(Carbon $date): void
    {
        $startOfDay = $date->copy()->startOfDay();
        $endOfDay = $date->copy()->endOfDay();

        // Get all products sold on this date
        $productSales = DB::table('order_items')
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereBetween('orders.ordered_at', [$startOfDay, $endOfDay])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'products.category_id',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('SUM(order_items.quantity * COALESCE(order_items.unit_cost, 0)) as cost_of_goods'),
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit'),
                DB::raw('SUM(order_items.discount_amount) as discount_given'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count')
            )
            ->groupBy('order_items.product_id', 'products.category_id')
            ->get();

        foreach ($productSales as $sale) {
            // Get current stock level
            $stockLevel = DB::table('products')
                ->where('id', $sale->product_id)
                ->value('stock_quantity');

            AnalyticsProductPerformance::updateOrCreate(
                [
                    'date' => $date->toDateString(),
                    'product_id' => $sale->product_id,
                ],
                [
                    'category_id' => $sale->category_id,
                    'units_sold' => $sale->units_sold,
                    'orders_count' => $sale->orders_count,
                    'revenue' => $sale->revenue,
                    'cost_of_goods' => $sale->cost_of_goods,
                    'profit' => $sale->profit,
                    'discount_given' => $sale->discount_given,
                    'stock_level' => $stockLevel ?? 0,
                    'stock_out_count' => $stockLevel === 0 ? 1 : 0,
                ]
            );
        }

        Log::info("Product performance aggregated for {$date->toDateString()}", ['products_count' => $productSales->count()]);
    }

    /**
     * Aggregate multiple days of data
     */
    public function aggregateDateRange(Carbon $startDate, Carbon $endDate): void
    {
        $currentDate = $startDate->copy();

        while ($currentDate->lte($endDate)) {
            $this->aggregateDailyMetrics($currentDate);
            $this->aggregateProductPerformance($currentDate);
            $currentDate->addDay();
        }

        Log::info("Date range aggregated", [
            'start' => $startDate->toDateString(),
            'end' => $endDate->toDateString()
        ]);
    }

    /**
     * Recalculate aggregates for the past N days
     */
    public function recalculateRecentDays(int $days = 30): void
    {
        $endDate = now();
        $startDate = now()->subDays($days);

        $this->aggregateDateRange($startDate, $endDate);
    }
}
