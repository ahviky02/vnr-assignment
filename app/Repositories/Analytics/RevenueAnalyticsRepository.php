<?php

namespace App\Repositories\Analytics;

use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RevenueAnalyticsRepository
{
    /**
     * Get total revenue from PAYMENTS table (actual received payments)
     */
    public function getTotalRevenue(Carbon $startDate, Carbon $endDate): float
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->sum('amount') ?? 0;
    }

    /**
     * Get daily revenue breakdown from PAYMENTS table (actual received revenue)
     */
    public function getDailyRevenue(Carbon $startDate, Carbon $endDate): Collection
    {
        // Get actual received payments (from payments table)
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->select(
                DB::raw('DATE(paid_at) as date'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(amount) as revenue'),
                DB::raw('SUM(amount - processing_fee) as net_revenue'),
                DB::raw('SUM(processing_fee) as total_fees'),
                DB::raw('AVG(amount) as avg_order_value'),
                DB::raw('COUNT(DISTINCT customer_id) as unique_customers')
            )
            ->groupBy(DB::raw('DATE(paid_at)'))
            ->orderBy('date')
            ->cursor()
            ->collect();
    }

    /**
     * Get monthly revenue breakdown
     */
    public function getMonthlyRevenue(Carbon $startDate, Carbon $endDate): Collection
    {
        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('DATE_FORMAT(ordered_at, "%Y-%m") as month'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('AVG(total_amount) as avg_order_value')
            )
            ->groupBy(DB::raw('DATE_FORMAT(ordered_at, "%Y-%m")'))
            ->orderBy('month')
            ->cursor()
            ->collect();
    }

    /**
     * Get revenue by payment method (chunked processing)
     */
    public function getRevenueByPaymentMethod(Carbon $startDate, Carbon $endDate): Collection
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as transaction_count'),
                DB::raw('SUM(amount) as total_revenue'),
                DB::raw('SUM(processing_fee) as total_fees'),
                DB::raw('AVG(amount) as avg_transaction')
            )
            ->groupBy('payment_method')
            ->orderByDesc('total_revenue')
            ->cursor()
            ->collect();
    }

    /**
     * Export revenue data in chunks (for large exports)
     */
    public function exportRevenueData(Carbon $startDate, Carbon $endDate, callable $callback): void
    {
        Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('DATE(ordered_at) as date'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('SUM(subtotal) as subtotal'),
                DB::raw('SUM(tax_amount) as tax'),
                DB::raw('SUM(shipping_cost) as shipping'),
                DB::raw('SUM(discount_amount) as discount'),
                DB::raw('AVG(total_amount) as avg_order_value')
            )
            ->groupBy(DB::raw('DATE(ordered_at)'))
            ->orderBy('date')
            ->chunk(100, function ($rows) use ($callback) {
                foreach ($rows as $row) {
                    $callback($row);
                }
            });
    }

    /**
     * Get revenue metrics summary
     */
    public function getRevenueMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $daily = $this->getDailyRevenue($startDate, $endDate);
        $monthly = $this->getMonthlyRevenue($startDate, $endDate);

        return [
            'summary' => [
                'total_revenue' => $daily->sum('revenue'),
                'total_orders' => $daily->sum('orders'),
                'average_order_value' => $daily->avg('avg_order_value') ?? 0,
                'total_discounts' => $daily->sum('discount'),
                'total_tax' => $daily->sum('tax'),
                'total_shipping' => $daily->sum('shipping'),
            ],
            'daily_breakdown' => $daily,
            'monthly_breakdown' => $monthly,
        ];
    }

    /**
     * Process large revenue export with streaming
     */
    public function streamRevenueExport(Carbon $startDate, Carbon $endDate, $fileHandle): void
    {
        // Write header
        fputcsv($fileHandle, ['Date', 'Orders', 'Revenue', 'Subtotal', 'Tax', 'Shipping', 'Discount', 'AOV']);
        
        // Stream data in chunks
        Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('DATE(ordered_at) as date'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('SUM(subtotal) as subtotal'),
                DB::raw('SUM(tax_amount) as tax'),
                DB::raw('SUM(shipping_cost) as shipping'),
                DB::raw('SUM(discount_amount) as discount'),
                DB::raw('AVG(total_amount) as avg_order_value')
            )
            ->groupBy(DB::raw('DATE(ordered_at)'))
            ->orderBy('date')
            ->chunk(500, function ($rows) use ($fileHandle) {
                foreach ($rows as $row) {
                    fputcsv($fileHandle, [
                        $row->date,
                        $row->orders,
                        $row->revenue,
                        $row->subtotal,
                        $row->tax,
                        $row->shipping,
                        $row->discount,
                        round($row->avg_order_value, 2),
                    ]);
                }
                // Flush output buffer to prevent memory issues
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            });
    }
}
