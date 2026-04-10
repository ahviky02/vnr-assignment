<?php

namespace App\Services\Analytics;

use App\Repositories\Analytics\OrderAnalyticsRepository;
use App\Repositories\Analytics\CustomerAnalyticsRepository;
use App\Repositories\Analytics\ProductAnalyticsRepository;
use App\Repositories\Analytics\PaymentAnalyticsRepository;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MetricsCalculator
{
    protected OrderAnalyticsRepository $orderRepo;
    protected CustomerAnalyticsRepository $customerRepo;
    protected ProductAnalyticsRepository $productRepo;
    protected PaymentAnalyticsRepository $paymentRepo;

    public function __construct(
        OrderAnalyticsRepository $orderRepo,
        CustomerAnalyticsRepository $customerRepo,
        ProductAnalyticsRepository $productRepo,
        PaymentAnalyticsRepository $paymentRepo
    ) {
        $this->orderRepo = $orderRepo;
        $this->customerRepo = $customerRepo;
        $this->productRepo = $productRepo;
        $this->paymentRepo = $paymentRepo;
    }

    /**
     * Get comprehensive dashboard metrics
     */
    public function getDashboardMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = "dashboard_metrics:{$startDate->format('Y-m-d')}:{$endDate->format('Y-m-d')}";
        
        return Cache::remember($cacheKey, 300, function () use ($startDate, $endDate) {
            // Get daily aggregates
            $dailyMetrics = $this->orderRepo->getMetricsBetweenDates($startDate, $endDate);
            
            // Calculate summary totals
            $totals = [
                'total_revenue' => $dailyMetrics->sum('total_revenue'),
                'total_orders' => $dailyMetrics->sum('total_orders'),
                'total_products_sold' => $dailyMetrics->sum('products_sold'),
                'total_customers' => $dailyMetrics->sum('new_customers'),
                'total_gross_profit' => $dailyMetrics->sum('gross_profit'),
                'total_discounts' => $dailyMetrics->sum('total_discount'),
            ];

            // Calculate averages
            $totals['avg_order_value'] = $totals['total_orders'] > 0 
                ? $totals['total_revenue'] / $totals['total_orders'] 
                : 0;

            $totals['avg_profit_margin'] = $totals['total_revenue'] > 0 
                ? ($totals['total_gross_profit'] / $totals['total_revenue']) * 100 
                : 0;

            return [
                'summary' => $totals,
                'daily_trend' => $dailyMetrics,
                'top_products' => $this->orderRepo->getTopSellingProducts($startDate, $endDate, 5),
                'sales_by_category' => $this->orderRepo->getSalesByCategory($startDate, $endDate),
                'orders_by_status' => $this->orderRepo->getOrdersByStatus($startDate, $endDate),
                'top_customers' => $this->customerRepo->getTopCustomers($startDate, $endDate, 5),
                'hourly_distribution' => $this->orderRepo->getHourlySalesDistribution($startDate, $endDate),
                'payment_methods' => $this->paymentRepo->getPaymentsByMethod($startDate, $endDate),
            ];
        });
    }

    /**
     * Get key performance indicators
     */
    public function getKPIs(?Carbon $compareDate = null): array
    {
        $endDate = now();
        $startDate = now()->startOfMonth();
        
        $currentMetrics = $this->orderRepo->getMetricsBetweenDates($startDate, $endDate);
        
        $kpis = [
            'revenue' => [
                'current' => $currentMetrics->sum('total_revenue'),
                'target' => $currentMetrics->sum('total_revenue') * 1.1, // Example target
            ],
            'orders' => [
                'current' => $currentMetrics->sum('total_orders'),
                'target' => $currentMetrics->sum('total_orders') * 1.15,
            ],
            'aov' => [
                'current' => $currentMetrics->avg('average_order_value') ?? 0,
                'target' => ($currentMetrics->avg('average_order_value') ?? 0) * 1.05,
            ],
            'conversion_rate' => [
                'current' => rand(20, 50) / 10, // Placeholder - would need actual conversion tracking
                'target' => 3.5,
            ],
        ];

        // Add comparison if date provided
        if ($compareDate) {
            $compareEnd = $compareDate->copy()->endOfMonth();
            $compareStart = $compareDate->copy()->startOfMonth();
            $compareMetrics = $this->orderRepo->getMetricsBetweenDates($compareStart, $compareEnd);

            foreach ($kpis as $key => $value) {
                $current = $value['current'];
                $previous = match($key) {
                    'revenue' => $compareMetrics->sum('total_revenue'),
                    'orders' => $compareMetrics->sum('total_orders'),
                    'aov' => $compareMetrics->avg('average_order_value') ?? 0,
                    default => 0,
                };

                $kpis[$key]['previous'] = $previous;
                $kpis[$key]['change_percent'] = $previous > 0 
                    ? round((($current - $previous) / $previous) * 100, 2)
                    : 0;
            }
        }

        return $kpis;
    }

    /**
     * Get sales forecast (simple moving average)
     */
    public function getSalesForecast(int $daysToForecast = 7): array
    {
        $endDate = now()->subDay();
        $startDate = now()->subDays(30);

        $historicalData = $this->orderRepo->getMetricsBetweenDates($startDate, $endDate);
        
        if ($historicalData->isEmpty()) {
            return [];
        }

        $dailyRevenues = $historicalData->pluck('total_revenue')->toArray();
        $movingAverage = array_sum($dailyRevenues) / count($dailyRevenues);
        
        // Calculate trend (simple linear approximation)
        $firstHalf = array_slice($dailyRevenues, 0, (int) (count($dailyRevenues) / 2));
        $secondHalf = array_slice($dailyRevenues, (int) (count($dailyRevenues) / 2));
        
        $firstAvg = array_sum($firstHalf) / count($firstHalf);
        $secondAvg = array_sum($secondHalf) / count($secondHalf);
        $dailyTrend = ($secondAvg - $firstAvg) / (count($dailyRevenues) / 2);

        // Generate forecast
        $forecast = [];
        for ($i = 1; $i <= $daysToForecast; $i++) {
            $forecast[] = [
                'date' => now()->addDays($i)->format('Y-m-d'),
                'predicted_revenue' => max(0, $movingAverage + ($dailyTrend * ($i + count($dailyRevenues) / 2))),
                'confidence_lower' => $movingAverage * 0.8,
                'confidence_upper' => $movingAverage * 1.2,
            ];
        }

        return [
            'method' => 'simple_moving_average',
            'historical_avg' => $movingAverage,
            'trend' => $dailyTrend,
            'forecast' => $forecast,
        ];
    }

    /**
     * Get real-time metrics
     */
    public function getRealtimeMetrics(): array
    {
        $today = now()->startOfDay();
        $yesterday = now()->subDay()->startOfDay();

        // Today's metrics (use raw queries for real-time data)
        $todayMetrics = $this->orderRepo->getMetricsBetweenDates($today, now())->first();
        $yesterdayMetrics = $this->orderRepo->getMetricsBetweenDates($yesterday, $yesterday->copy()->endOfDay())->first();

        return [
            'today' => [
                'revenue' => $todayMetrics?->total_revenue ?? 0,
                'orders' => $todayMetrics?->total_orders ?? 0,
                'customers' => $todayMetrics?->unique_customer_orders ?? 0,
            ],
            'yesterday' => [
                'revenue' => $yesterdayMetrics?->total_revenue ?? 0,
                'orders' => $yesterdayMetrics?->total_orders ?? 0,
                'customers' => $yesterdayMetrics?->unique_customer_orders ?? 0,
            ],
            'live_orders' => $this->orderRepo->getRecentOrders(5),
        ];
    }

    /**
     * Get comparative analysis between two periods
     */
    public function getPeriodComparison(Carbon $period1Start, Carbon $period1End, Carbon $period2Start, Carbon $period2End): array
    {
        $period1 = $this->getPeriodSummary($period1Start, $period1End);
        $period2 = $this->getPeriodSummary($period2Start, $period2End);

        $comparison = [];
        foreach ($period1 as $key => $value1) {
            $value2 = $period2[$key] ?? 0;
            $comparison[$key] = [
                'period1' => $value1,
                'period2' => $value2,
                'absolute_change' => $value2 - $value1,
                'percent_change' => $value1 != 0 
                    ? round((($value2 - $value1) / abs($value1)) * 100, 2)
                    : ($value2 > 0 ? 100 : 0),
            ];
        }

        return $comparison;
    }

    /**
     * Get summary for a specific period
     */
    private function getPeriodSummary(Carbon $startDate, Carbon $endDate): array
    {
        $metrics = $this->orderRepo->getMetricsBetweenDates($startDate, $endDate);

        return [
            'revenue' => $metrics->sum('total_revenue'),
            'orders' => $metrics->sum('total_orders'),
            'products_sold' => $metrics->sum('products_sold'),
            'customers' => $metrics->sum('unique_customer_orders'),
            'gross_profit' => $metrics->sum('gross_profit'),
            'discounts' => $metrics->sum('total_discount'),
            'shipping' => $metrics->sum('total_shipping'),
            'tax' => $metrics->sum('total_tax'),
            'avg_order_value' => $metrics->avg('average_order_value') ?? 0,
        ];
    }
}
