<?php

namespace App\Repositories\Analytics;

use App\Models\Product;
use App\Models\OrderItem;
use App\Models\AnalyticsProductPerformance;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductAnalyticsRepository
{
    public function getProductPerformance(Carbon $startDate, Carbon $endDate, ?int $productId = null): Collection
    {
        $query = AnalyticsProductPerformance::betweenDates($startDate, $endDate);

        if ($productId) {
            $query->forProduct($productId);
        }

        return $query->with(['product', 'category'])
            ->select(
                'product_id',
                'category_id',
                DB::raw('SUM(units_sold) as total_units'),
                DB::raw('SUM(revenue) as total_revenue'),
                DB::raw('SUM(profit) as total_profit'),
                DB::raw('SUM(orders_count) as total_orders'),
                DB::raw('AVG(stock_level) as avg_stock')
            )
            ->groupBy('product_id', 'category_id')
            ->orderByDesc('total_revenue')
            ->get();
    }

    public function getCategoryPerformance(Carbon $startDate, Carbon $endDate): Collection
    {
        return AnalyticsProductPerformance::betweenDates($startDate, $endDate)
            ->with('category')
            ->select(
                'category_id',
                DB::raw('SUM(units_sold) as total_units'),
                DB::raw('SUM(revenue) as total_revenue'),
                DB::raw('SUM(profit) as total_profit'),
                DB::raw('SUM(orders_count) as total_orders'),
                DB::raw('COUNT(DISTINCT product_id) as products_count')
            )
            ->groupBy('category_id')
            ->orderByDesc('total_revenue')
            ->get();
    }

    public function getLowStockProducts(int $threshold = 10): Collection
    {
        return Product::with('category')
            ->where(function ($query) use ($threshold) {
                $query->whereColumn('stock_quantity', '<=', 'min_stock_level')
                      ->orWhere('stock_quantity', '<=', $threshold);
            })
            ->where('status', 'active')
            ->orderBy('stock_quantity')
            ->get();
    }

    public function getInventoryValue(): object
    {
        return Product::select(
            DB::raw('COUNT(*) as total_products'),
            DB::raw('SUM(stock_quantity) as total_units'),
            DB::raw('SUM(stock_quantity * base_price) as retail_value'),
            DB::raw('SUM(stock_quantity * COALESCE(cost_price, 0)) as cost_value'),
            DB::raw('SUM(stock_quantity * (base_price - COALESCE(cost_price, 0))) as potential_profit')
        )->first();
    }

    public function getProductProfitability(int $productId, Carbon $startDate, Carbon $endDate): ?object
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('order_items.product_id', $productId)
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('SUM(order_items.quantity * COALESCE(order_items.unit_cost, 0)) as cost'),
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit'),
                DB::raw('AVG(order_items.unit_price) as avg_selling_price')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->first();
    }

    public function getProductsNeverSold(int $limit = 50): Collection
    {
        return Product::leftJoin('order_items', 'products.id', '=', 'order_items.product_id')
            ->whereNull('order_items.id')
            ->where('products.status', 'active')
            ->select('products.*')
            ->limit($limit)
            ->get();
    }

    public function getStockMovement(Carbon $startDate, Carbon $endDate, ?int $productId = null): Collection
    {
        $query = OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled');

        if ($productId) {
            $query->where('order_items.product_id', $productId);
        }

        return $query->select(
                'order_items.product_id',
                'order_items.product_name',
                DB::raw('DATE(orders.ordered_at) as date'),
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name', DB::raw('DATE(orders.ordered_at)'))
            ->orderBy('date')
            ->get();
    }

    public function getTopProfitableProducts(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_sku',
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as total_profit'),
                DB::raw('SUM(order_items.total_price) as total_revenue'),
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('CASE 
                    WHEN SUM(order_items.total_price) > 0 
                    THEN (SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) / SUM(order_items.total_price)) * 100 
                    ELSE 0 
                END as profit_margin')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.product_sku')
            ->orderByDesc('total_profit')
            ->limit($limit)
            ->get();
    }
}
