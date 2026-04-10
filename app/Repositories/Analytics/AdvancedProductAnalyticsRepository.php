<?php

namespace App\Repositories\Analytics;

use App\Models\Product;
use App\Models\OrderItem;
use App\Models\Category;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdvancedProductAnalyticsRepository
{
    /**
     * Get top selling products with detailed metrics
     */
    public function getTopSellingProducts(Carbon $startDate, Carbon $endDate, int $limit = 20): Collection
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_sku',
                'categories.name as category_name',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw('AVG(order_items.unit_price) as avg_selling_price'),
                DB::raw('SUM(order_items.discount_amount) as total_discounts')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.product_sku', 'categories.name')
            ->orderByDesc('units_sold')
            ->limit($limit)
            ->get();
    }

    /**
     * Get category-wise revenue share
     */
    public function getCategoryRevenueShare(Carbon $startDate, Carbon $endDate): Collection
    {
        // Calculate total revenue once
        $totalRevenue = $this->getTotalRevenue($startDate, $endDate);
        
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->where('orders.ordered_at', '>=', $startDate)
            ->where('orders.ordered_at', '<=', $endDate)
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'categories.id as category_id',
                'categories.name as category_name',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit'),
                DB::raw('COUNT(DISTINCT order_items.product_id) as products_count'),
                DB::raw('COUNT(DISTINCT orders.id) as orders_count')
            )
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(function ($item) use ($totalRevenue) {
                $item->revenue_share_percentage = $totalRevenue > 0 
                    ? round(($item->revenue / $totalRevenue) * 100, 2) 
                    : 0;
                return $item;
            });
    }

    /**
     * Get products with declining sales (last 3 months comparison)
     */
    public function getProductsWithDecliningSales(int $months = 3, int $limit = 50): Collection
    {
        $now = now();
        $currentPeriodEnd = $now->format('Y-m-d H:i:s');
        $currentPeriodStart = $now->copy()->subMonths($months)->format('Y-m-d H:i:s');
        $previousPeriodEnd = $now->copy()->subMonths($months)->subDay()->format('Y-m-d H:i:s');
        $previousPeriodStart = $now->copy()->subMonths($months * 2)->subDay()->format('Y-m-d H:i:s');

        // Use a single raw query for better performance
        $sql = "
            SELECT 
                c.product_id,
                c.product_name,
                c.product_sku,
                COALESCE(p.previous_units, 0) as previous_units,
                COALESCE(c.current_units, 0) as current_units,
                COALESCE(p.previous_revenue, 0) as previous_revenue,
                COALESCE(c.current_revenue, 0) as current_revenue,
                CASE 
                    WHEN p.previous_units > 0 THEN ROUND(((c.current_units - p.previous_units) / p.previous_units) * 100, 2)
                    ELSE 0 
                END as units_change_percent,
                CASE 
                    WHEN p.previous_revenue > 0 THEN ROUND(((c.current_revenue - p.previous_revenue) / p.previous_revenue) * 100, 2)
                    ELSE 0 
                END as revenue_change_percent
            FROM (
                SELECT 
                    oi.product_id,
                    MAX(oi.product_name) as product_name,
                    MAX(oi.product_sku) as product_sku,
                    SUM(oi.quantity) as current_units,
                    SUM(oi.total_price) as current_revenue
                FROM order_items oi
                INNER JOIN orders o ON oi.order_id = o.id
                WHERE o.ordered_at BETWEEN ? AND ?
                    AND o.status != 'cancelled'
                GROUP BY oi.product_id
            ) c
            LEFT JOIN (
                SELECT 
                    oi.product_id,
                    SUM(oi.quantity) as previous_units,
                    SUM(oi.total_price) as previous_revenue
                FROM order_items oi
                INNER JOIN orders o ON oi.order_id = o.id
                WHERE o.ordered_at BETWEEN ? AND ?
                    AND o.status != 'cancelled'
                GROUP BY oi.product_id
            ) p ON c.product_id = p.product_id
            WHERE (p.previous_units > 0 AND ((c.current_units - p.previous_units) / p.previous_units) < -0.10)
               OR (p.previous_revenue > 0 AND ((c.current_revenue - p.previous_revenue) / p.previous_revenue) < -0.10)
            ORDER BY units_change_percent ASC
            LIMIT ?
        ";

        $results = DB::select($sql, [
            $currentPeriodStart, $currentPeriodEnd,
            $previousPeriodStart, $previousPeriodEnd,
            $limit
        ]);

        return collect($results);
    }

    /**
     * Get trending products (increasing sales)
     */
    public function getTrendingProducts(int $months = 3, int $limit = 20): Collection
    {
        $now = now();
        $currentPeriodStart = $now->copy()->subMonths($months);
        $previousPeriodEnd = $currentPeriodStart->copy()->subDay();
        $previousPeriodStart = $previousPeriodEnd->copy()->subMonths($months);

        $currentSales = OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$currentPeriodStart, $now])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                DB::raw('SUM(order_items.quantity) as current_units')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->get()
            ->keyBy('product_id');

        $previousSales = OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereBetween('orders.ordered_at', [$previousPeriodStart, $previousPeriodEnd])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                DB::raw('SUM(order_items.quantity) as previous_units')
            )
            ->groupBy('order_items.product_id')
            ->get()
            ->keyBy('product_id');

        $trending = collect();
        
        foreach ($currentSales as $productId => $current) {
            $previous = $previousSales->get($productId);
            
            if ($previous && $previous->previous_units > 0) {
                $growth = (($current->current_units - $previous->previous_units) / $previous->previous_units) * 100;
                
                if ($growth > 20) {
                    $trending->push([
                        'product_id' => $productId,
                        'product_name' => $current->product_name,
                        'previous_units' => $previous->previous_units,
                        'current_units' => $current->current_units,
                        'growth_percent' => round($growth, 2),
                    ]);
                }
            }
        }

        return $trending->sortByDesc('growth_percent')->take($limit)->values();
    }

    /**
     * Get product performance matrix
     */
    public function getProductPerformanceMatrix(Carbon $startDate, Carbon $endDate): array
    {
        $products = OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'order_items.product_id', '=', 'products.id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.total_price) as revenue'),
                DB::raw('AVG(order_items.unit_price) as avg_price'),
                DB::raw('COUNT(DISTINCT orders.customer_id) as unique_customers')
            )
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->get();

        $totalRevenue = $products->sum('revenue');
        $avgUnits = $products->avg('units_sold');

        return [
            'stars' => $products->filter(fn($p) => $p->units_sold > $avgUnits && $p->revenue > ($totalRevenue * 0.05)),
            'cash_cows' => $products->filter(fn($p) => $p->units_sold <= $avgUnits && $p->revenue > ($totalRevenue * 0.05)),
            'question_marks' => $products->filter(fn($p) => $p->units_sold > $avgUnits && $p->revenue <= ($totalRevenue * 0.05)),
            'dogs' => $products->filter(fn($p) => $p->units_sold <= $avgUnits && $p->revenue <= ($totalRevenue * 0.05)),
        ];
    }

    /**
     * Get inventory turnover rate
     */
    public function getInventoryTurnover(Carbon $startDate, Carbon $endDate): Collection
    {
        return Product::where('status', 'active')
            ->select('id', 'name', 'sku', 'stock_quantity', 'cost_price')
            ->get()
            ->map(function ($product) use ($startDate, $endDate) {
                $sold = OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
                    ->where('order_items.product_id', $product->id)
                    ->whereBetween('orders.ordered_at', [$startDate, $endDate])
                    ->where('orders.status', '!=', 'cancelled')
                    ->sum('order_items.quantity');

                $avgInventory = ($product->stock_quantity + ($product->stock_quantity + $sold)) / 2;
                $turnover = $avgInventory > 0 ? $sold / $avgInventory : 0;

                return [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'units_sold' => $sold,
                    'current_stock' => $product->stock_quantity,
                    'avg_inventory' => $avgInventory,
                    'turnover_rate' => round($turnover, 2),
                    'days_to_sell' => $sold > 0 ? round(($endDate->diffInDays($startDate) + 1) / $turnover, 0) : null,
                ];
            })
            ->sortByDesc('turnover_rate')
            ->values();
    }

    private function getTotalRevenue(Carbon $startDate, Carbon $endDate): float
    {
        return OrderItem::join('orders', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.ordered_at', '>=', $startDate)
            ->where('orders.ordered_at', '<=', $endDate)
            ->where('orders.status', '!=', 'cancelled')
            ->sum('order_items.total_price') ?? 0;
    }
}
