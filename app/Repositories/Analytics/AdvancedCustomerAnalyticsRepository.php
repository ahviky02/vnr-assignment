<?php

namespace App\Repositories\Analytics;

use App\Models\Customer;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdvancedCustomerAnalyticsRepository
{
    /**
     * Get new vs returning customers breakdown
     */
    public function getNewVsReturningCustomers(Carbon $startDate, Carbon $endDate): array
    {
        // New customers (first order in this period)
        $newCustomers = Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->whereNotExists(function ($query) use ($startDate) {
                $query->select(DB::raw(1))
                    ->from('orders as o2')
                    ->whereColumn('o2.customer_id', 'orders.customer_id')
                    ->where('o2.ordered_at', '<', $startDate)
                    ->where('o2.status', '!=', 'cancelled');
            })
            ->distinct('customer_id')
            ->count('customer_id');

        // Returning customers (had orders before this period)
        $returningCustomers = Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->whereExists(function ($query) use ($startDate) {
                $query->select(DB::raw(1))
                    ->from('orders as o2')
                    ->whereColumn('o2.customer_id', 'orders.customer_id')
                    ->where('o2.ordered_at', '<', $startDate)
                    ->where('o2.status', '!=', 'cancelled');
            })
            ->distinct('customer_id')
            ->count('customer_id');

        $total = $newCustomers + $returningCustomers;

        return [
            'new_customers' => $newCustomers,
            'returning_customers' => $returningCustomers,
            'total_unique_customers' => $total,
            'new_percentage' => $total > 0 ? round(($newCustomers / $total) * 100, 2) : 0,
            'returning_percentage' => $total > 0 ? round(($returningCustomers / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Get top 10 customers by lifetime value
     */
    public function getTopCustomersByLTV(int $limit = 10): Collection
    {
        return Customer::join('orders', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'customers.id',
                'customers.first_name',
                'customers.last_name',
                'customers.email',
                'customers.customer_type',
                'customers.created_at as customer_since',
                DB::raw('COUNT(orders.id) as total_orders'),
                DB::raw('SUM(orders.total_amount) as lifetime_value'),
                DB::raw('AVG(orders.total_amount) as avg_order_value'),
                DB::raw('MIN(orders.ordered_at) as first_order_date'),
                DB::raw('MAX(orders.ordered_at) as last_order_date'),
                DB::raw('DATEDIFF(MAX(orders.ordered_at), MIN(orders.ordered_at)) as customer_lifespan_days'),
                DB::raw('SUM(orders.total_amount) / NULLIF(DATEDIFF(MAX(orders.ordered_at), MIN(orders.ordered_at)), 0) * 30 as monthly_value')
            )
            ->groupBy('customers.id', 'customers.first_name', 'customers.last_name', 'customers.email', 'customers.customer_type', 'customers.created_at')
            ->orderByDesc('lifetime_value')
            ->limit($limit)
            ->get();
    }

    /**
     * Get customer retention rate (monthly)
     */
    public function getMonthlyRetentionRate(int $monthsBack = 6): Collection
    {
        $results = collect();
        $now = now()->startOfMonth();

        for ($i = 0; $i < $monthsBack; $i++) {
            $monthStart = $now->copy()->subMonths($i);
            $monthEnd = $monthStart->copy()->endOfMonth();
            
            // Get customers who ordered in this month
            $customersInMonth = Order::whereBetween('ordered_at', [$monthStart, $monthEnd])
                ->where('status', '!=', 'cancelled')
                ->select('customer_id', DB::raw('COUNT(*) as order_count'))
                ->groupBy('customer_id')
                ->get();

            $totalCustomers = $customersInMonth->count();
            
            if ($totalCustomers === 0) {
                $results->push([
                    'month' => $monthStart->format('Y-m'),
                    'month_name' => $monthStart->format('F Y'),
                    'total_customers' => 0,
                    'retained_customers' => 0,
                    'retention_rate' => 0,
                ]);
                continue;
            }

            // Check how many ordered in the following month
            $nextMonthStart = $monthStart->copy()->addMonth();
            $nextMonthEnd = $nextMonthStart->copy()->endOfMonth();
            
            $retainedCustomers = Order::whereBetween('ordered_at', [$nextMonthStart, $nextMonthEnd])
                ->where('status', '!=', 'cancelled')
                ->whereIn('customer_id', $customersInMonth->pluck('customer_id'))
                ->distinct('customer_id')
                ->count('customer_id');

            $results->push([
                'month' => $monthStart->format('Y-m'),
                'month_name' => $monthStart->format('F Y'),
                'total_customers' => $totalCustomers,
                'retained_customers' => $retainedCustomers,
                'retention_rate' => round(($retainedCustomers / $totalCustomers) * 100, 2),
            ]);
        }

        return $results;
    }

    /**
     * Get cohort analysis
     */
    public function getCohortAnalysis(int $months = 6): array
    {
        $cohorts = [];
        $now = now()->startOfMonth();

        for ($i = 0; $i < $months; $i++) {
            $cohortMonth = $now->copy()->subMonths($i);
            $cohortStart = $cohortMonth->copy()->startOfMonth();
            $cohortEnd = $cohortMonth->copy()->endOfMonth();

            // Get first-time customers in this cohort month
            $firstTimeCustomers = Order::whereBetween('ordered_at', [$cohortStart, $cohortEnd])
                ->where('status', '!=', 'cancelled')
                ->whereNotExists(function ($query) use ($cohortStart) {
                    $query->select(DB::raw(1))
                        ->from('orders as o2')
                        ->whereColumn('o2.customer_id', 'orders.customer_id')
                        ->where('o2.ordered_at', '<', $cohortStart)
                        ->where('o2.status', '!=', 'cancelled');
                })
                ->distinct('customer_id')
                ->pluck('customer_id');

            $cohortSize = $firstTimeCustomers->count();
            
            if ($cohortSize === 0) {
                continue;
            }

            $cohortData = [
                'cohort_month' => $cohortMonth->format('Y-m'),
                'cohort_size' => $cohortSize,
                'months' => [],
            ];

            // Track retention for subsequent months
            for ($j = 0; $j <= min($i, 5); $j++) {
                $checkMonthStart = $cohortStart->copy()->addMonths($j);
                $checkMonthEnd = $checkMonthStart->copy()->endOfMonth();

                $activeCustomers = Order::whereBetween('ordered_at', [$checkMonthStart, $checkMonthEnd])
                    ->where('status', '!=', 'cancelled')
                    ->whereIn('customer_id', $firstTimeCustomers)
                    ->distinct('customer_id')
                    ->count('customer_id');

                $cohortData['months']["month_{$j}"] = [
                    'active_customers' => $activeCustomers,
                    'retention_rate' => round(($activeCustomers / $cohortSize) * 100, 2),
                ];
            }

            $cohorts[] = $cohortData;
        }

        return $cohorts;
    }

    /**
     * Get customer acquisition cost (estimated)
     */
    public function getCustomerAcquisitionMetrics(Carbon $startDate, Carbon $endDate): array
    {
        $newCustomers = Customer::whereBetween('created_at', [$startDate, $endDate])->count();
        
        // Total marketing spend estimate (using discount as proxy)
        $totalDiscounts = Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->sum('discount_amount');

        return [
            'new_customers' => $newCustomers,
            'total_discounts_given' => $totalDiscounts,
            'estimated_cac' => $newCustomers > 0 ? round($totalDiscounts / $newCustomers, 2) : 0,
        ];
    }

    /**
     * Get customer frequency distribution
     */
    public function getCustomerFrequencyDistribution(Carbon $startDate, Carbon $endDate): Collection
    {
        return Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select('customer_id', DB::raw('COUNT(*) as order_count'))
            ->groupBy('customer_id')
            ->get()
            ->groupBy(function ($item) {
                $count = $item->order_count;
                if ($count === 1) return '1 order';
                if ($count <= 3) return '2-3 orders';
                if ($count <= 5) return '4-5 orders';
                if ($count <= 10) return '6-10 orders';
                return '10+ orders';
            })
            ->map(function ($group, $segment) {
                return [
                    'segment' => $segment,
                    'customer_count' => $group->count(),
                    'total_orders' => $group->sum('order_count'),
                    'percentage' => 0, // Will calculate after
                ];
            })
            ->values();
    }
}
