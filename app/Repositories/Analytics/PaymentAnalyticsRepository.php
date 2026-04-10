<?php

namespace App\Repositories\Analytics;

use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PaymentAnalyticsRepository
{
    public function getPaymentsOverTime(Carbon $startDate, Carbon $endDate, string $groupBy = 'day'): Collection
    {
        $format = match($groupBy) {
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            'year' => '%Y',
            default => '%Y-%m-%d',
        };

        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->select(
                DB::raw("DATE_FORMAT(paid_at, '{$format}') as period"),
                DB::raw('COUNT(*) as total_payments'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END) as successful_amount'),
                DB::raw('SUM(CASE WHEN status = "failed" THEN amount ELSE 0 END) as failed_amount'),
                DB::raw('SUM(processing_fee) as total_fees'),
                DB::raw('COUNT(CASE WHEN status = "completed" THEN 1 END) as successful_count'),
                DB::raw('COUNT(CASE WHEN status = "failed" THEN 1 END) as failed_count')
            )
            ->groupBy('period')
            ->orderBy('period')
            ->get();
    }

    public function getPaymentsByMethod(Carbon $startDate, Carbon $endDate): Collection
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as count'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END) as total_amount'),
                DB::raw('SUM(processing_fee) as total_fees'),
                DB::raw('COUNT(CASE WHEN status = "completed" THEN 1 END) as successful_count'),
                DB::raw('COUNT(CASE WHEN status = "failed" THEN 1 END) as failed_count')
            )
            ->groupBy('payment_method')
            ->orderByDesc('total_amount')
            ->get();
    }

    public function getPaymentSuccessRate(Carbon $startDate, Carbon $endDate): float
    {
        $stats = Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw('COUNT(CASE WHEN status = "completed" THEN 1 END) as successful')
            )
            ->first();

        return $stats && $stats->total > 0 
            ? ($stats->successful / $stats->total) * 100 
            : 0;
    }

    public function getAveragePaymentProcessingTime(Carbon $startDate, Carbon $endDate): ?float
    {
        $avg = Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->whereNotNull('paid_at')
            ->select(
                DB::raw('AVG(TIMESTAMPDIFF(SECOND, created_at, paid_at)) as avg_seconds')
            )
            ->value('avg_seconds');

        return $avg ? round($avg / 60, 2) : null; // Return in minutes
    }

    public function getRefundsReport(Carbon $startDate, Carbon $endDate): Collection
    {
        return Payment::where('status', 'refunded')
            ->whereBetween('updated_at', [$startDate, $endDate])
            ->with(['order', 'customer'])
            ->select(
                'id',
                'order_id',
                'customer_id',
                'amount',
                'payment_method',
                DB::raw('updated_at as refunded_at')
            )
            ->orderByDesc('updated_at')
            ->get();
    }

    public function getPaymentGatewayPerformance(Carbon $startDate, Carbon $endDate): Collection
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->whereNotNull('gateway')
            ->select(
                'gateway',
                DB::raw('COUNT(*) as total_transactions'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END) as total_volume'),
                DB::raw('SUM(processing_fee) as total_fees'),
                DB::raw('AVG(processing_fee) as avg_fee'),
                DB::raw('COUNT(CASE WHEN status = "completed" THEN 1 END) as successful'),
                DB::raw('COUNT(CASE WHEN status = "failed" THEN 1 END) as failed')
            )
            ->groupBy('gateway')
            ->orderByDesc('total_volume')
            ->get();
    }

    public function getPendingPayments(int $olderThanHours = 24): Collection
    {
        return Payment::where('status', 'pending')
            ->where('created_at', '<=', now()->subHours($olderThanHours))
            ->with(['order', 'customer'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function getTotalRevenue(Carbon $startDate, Carbon $endDate): float
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->sum('amount') ?? 0;
    }

    public function getNetRevenue(Carbon $startDate, Carbon $endDate): float
    {
        return Payment::whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->select(DB::raw('SUM(amount - processing_fee) as net'))
            ->value('net') ?? 0;
    }
}
