<?php

namespace App\Repositories\Analytics;

use App\Models\Customer;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CustomerAnalyticsRepository
{
    public function getTopCustomers(Carbon $startDate, Carbon $endDate, int $limit = 10): Collection
    {
        return Customer::join('orders', 'customers.id', '=', 'orders.customer_id')
            ->whereBetween('orders.ordered_at', [$startDate, $endDate])
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'customers.id',
                'customers.first_name',
                'customers.last_name',
                'customers.email',
                'customers.customer_type',
                DB::raw('COUNT(orders.id) as total_orders'),
                DB::raw('SUM(orders.total_amount) as total_spent'),
                DB::raw('AVG(orders.total_amount) as avg_order_value'),
                DB::raw('MAX(orders.ordered_at) as last_order_date')
            )
            ->groupBy('customers.id', 'customers.first_name', 'customers.last_name', 'customers.email', 'customers.customer_type')
            ->orderByDesc('total_spent')
            ->limit($limit)
            ->get();
    }

    public function getCustomerLifetimeValue(int $customerId): ?object
    {
        return Order::where('customer_id', $customerId)
            ->where('status', '!=', 'cancelled')
            ->select(
                'customer_id',
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(total_amount) as total_spent'),
                DB::raw('AVG(total_amount) as avg_order_value'),
                DB::raw('MIN(ordered_at) as first_order'),
                DB::raw('MAX(ordered_at) as last_order'),
                DB::raw('DATEDIFF(MAX(ordered_at), MIN(ordered_at)) as customer_lifespan_days')
            )
            ->groupBy('customer_id')
            ->first();
    }

    public function getCustomerSegments(): Collection
    {
        return Customer::select(
                'customer_type',
                DB::raw('COUNT(*) as count'),
                DB::raw('COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_last_30_days')
            )
            ->groupBy('customer_type')
            ->get();
    }

    public function getCustomerAcquisitionOverTime(Carbon $startDate, Carbon $endDate): Collection
    {
        return Customer::whereBetween('created_at', [$startDate, $endDate])
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('COUNT(*) as new_customers')
            )
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();
    }

    public function getCustomerRetentionRate(Carbon $startDate, Carbon $endDate): float
    {
        // Get customers who made their first purchase in the first half of the period
        $periodDays = $startDate->diffInDays($endDate);
        $midPoint = $startDate->copy()->addDays((int) ($periodDays / 2));

        $firstTimeCustomers = Order::whereBetween('ordered_at', [$startDate, $midPoint])
            ->where('status', '!=', 'cancelled')
            ->select('customer_id')
            ->distinct()
            ->pluck('customer_id');

        if ($firstTimeCustomers->isEmpty()) {
            return 0;
        }

        $returningCustomers = Order::whereBetween('ordered_at', [$midPoint, $endDate])
            ->where('status', '!=', 'cancelled')
            ->whereIn('customer_id', $firstTimeCustomers)
            ->select('customer_id')
            ->distinct()
            ->count();

        return ($returningCustomers / $firstTimeCustomers->count()) * 100;
    }

    public function getChurnedCustomers(Carbon $startDate, Carbon $endDate, int $inactiveDays = 90): Collection
    {
        return Customer::whereHas('orders', function ($query) use ($startDate, $endDate) {
                $query->whereBetween('ordered_at', [$startDate, $endDate])
                      ->where('status', '!=', 'cancelled');
            })
            ->whereDoesntHave('orders', function ($query) use ($endDate, $inactiveDays) {
                $query->where('ordered_at', '>=', $endDate->copy()->subDays($inactiveDays))
                      ->where('status', '!=', 'cancelled');
            })
            ->with(['orders' => function ($query) {
                $query->where('status', '!=', 'cancelled')
                      ->orderByDesc('ordered_at');
            }])
            ->get();
    }

    public function getGeographicDistribution(): Collection
    {
        return Customer::select(
                'country',
                'state',
                DB::raw('COUNT(*) as customer_count'),
                DB::raw('(SELECT SUM(total_amount) FROM orders WHERE orders.customer_id = customers.id AND orders.status != "cancelled") as total_revenue')
            )
            ->whereNotNull('country')
            ->groupBy('country', 'state')
            ->orderByDesc('customer_count')
            ->get();
    }

    public function getCustomersByOrderFrequency(Carbon $startDate, Carbon $endDate): Collection
    {
        $results = Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                'customer_id',
                DB::raw('COUNT(*) as order_count')
            )
            ->groupBy('customer_id')
            ->get();

        return $results->groupBy(function ($item) {
                $count = $item->order_count;
                if ($count === 1) return 'One-time';
                if ($count <= 3) return 'Occasional (2-3)';
                if ($count <= 5) return 'Regular (4-5)';
                if ($count <= 10) return 'Frequent (6-10)';
                return 'VIP (10+)';
            })
            ->map(function ($group, $segment) {
                return [
                    'segment' => $segment,
                    'customer_count' => $group->count(),
                    'total_orders' => $group->sum('order_count'),
                ];
            })
            ->values();
    }

    public function getRecentCustomers(int $limit = 10): Collection
    {
        return Customer::withCount(['orders' => function ($query) {
                $query->where('status', '!=', 'cancelled');
            }])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }
}
