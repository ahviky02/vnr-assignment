<?php

namespace App\Repositories\Analytics;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\AnalyticsDailyAggregate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderAnalyticsRepository
{
    public function getRevenueOverTime(Carbon $startDate, Carbon $endDate, string $groupBy = 'day'): Collection
    {
        $format = match($groupBy) {
            'hour' => '%Y-%m-%d %H:00:00',
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            'year' => '%Y',
            default => '%Y-%m-%d',
        };

        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw("DATE_FORMAT(ordered_at, '{$format}') as period"),
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(total_amount) as total_revenue'),
                DB::raw('SUM(subtotal) as subtotal'),
                DB::raw('SUM(tax_amount) as tax'),
                DB::raw('SUM(shipping_cost) as shipping'),
                DB::raw('SUM(discount_amount) as discount'),
                DB::raw('AVG(total_amount) as avg_order_value')
            )
            ->groupBy('period')
            ->orderBy('period')
            ->get();
    }

    public function getOrdersByStatus(Carbon $startDate, Carbon $endDate): Collection
    {
        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->select('status', DB::raw('COUNT(*) as count'), DB::raw('SUM(total_amount) as total'))
            ->groupBy('status')
            ->get();
    }

    public function getTopSellingProducts(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_sku',
                DB::raw('SUM(order_items.quantity) as total_quantity'),
                DB::raw('SUM(order_items.total_price) as total_revenue'),
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as total_profit'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.product_sku')
            ->orderByDesc('total_quantity')
            ->limit($limit)
            ->get();
    }

    public function getSalesByCategory(Carbon $startDate, Carbon $endDate): Collection
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'categories.id as category_id',
                'categories.name as category_name',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('COUNT(DISTINCT orders.id) as orders_count')
            )
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get();
    }

    public function getDailyMetrics(Carbon $date): ?AnalyticsDailyAggregate
    {
        return AnalyticsDailyAggregate::forDate($date)->first();
    }

    public function getMetricsBetweenDates(Carbon $startDate, Carbon $endDate): Collection
    {
        return AnalyticsDailyAggregate::betweenDates($startDate, $endDate)
            ->orderBy('date')
            ->get();
    }

    public function getCustomerOrderMetrics(Carbon $startDate, Carbon $endDate): object
    {
        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('COUNT(DISTINCT customer_id) as unique_customers'),
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(total_amount) as total_revenue'),
                DB::raw('AVG(total_amount) as avg_order_value'),
                DB::raw('COUNT(*) / COUNT(DISTINCT customer_id) as orders_per_customer')
            )
            ->first();
    }

    public function getRepeatCustomerRate(Carbon $startDate, Carbon $endDate): float
    {
        $customerOrders = Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select('customer_id', DB::raw('COUNT(*) as order_count'))
            ->groupBy('customer_id')
            ->get();

        $totalCustomers = $customerOrders->count();
        $repeatCustomers = $customerOrders->where('order_count', '>', 1)->count();

        return $totalCustomers > 0 ? ($repeatCustomers / $totalCustomers) * 100 : 0;
    }

    public function getHourlySalesDistribution(Carbon $startDate, Carbon $endDate): Collection
    {
        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('HOUR(ordered_at) as hour'),
                DB::raw('COUNT(*) as order_count'),
                DB::raw('SUM(total_amount) as revenue')
            )
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();
    }

    public function getRecentOrders(int $limit = 10): Collection
    {
        return Order::with(['customer', 'items'])
            ->orderByDesc('ordered_at')
            ->limit($limit)
            ->get();
    }
}
