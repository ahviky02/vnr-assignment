<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Repositories\Analytics\RevenueAnalyticsRepository;
use App\Repositories\Analytics\AdvancedCustomerAnalyticsRepository;
use App\Repositories\Analytics\AdvancedProductAnalyticsRepository;
use App\Repositories\Analytics\OrderAnalyticsRepository;
use App\Services\Analytics\MetricsCalculator;
use App\Services\Analytics\ExportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    protected RevenueAnalyticsRepository $revenueRepo;
    protected AdvancedCustomerAnalyticsRepository $customerRepo;
    protected AdvancedProductAnalyticsRepository $productRepo;
    protected OrderAnalyticsRepository $orderRepo;
    protected MetricsCalculator $metricsCalculator;
    protected ExportService $exportService;

    public function __construct(
        RevenueAnalyticsRepository $revenueRepo,
        AdvancedCustomerAnalyticsRepository $customerRepo,
        AdvancedProductAnalyticsRepository $productRepo,
        OrderAnalyticsRepository $orderRepo,
        MetricsCalculator $metricsCalculator,
        ExportService $exportService
    ) {
        $this->revenueRepo = $revenueRepo;
        $this->customerRepo = $customerRepo;
        $this->productRepo = $productRepo;
        $this->orderRepo = $orderRepo;
        $this->metricsCalculator = $metricsCalculator;
        $this->exportService = $exportService;
    }

    private function checkAnalyticsAccess(): void
    {
        if (!Auth::check()) {
            abort(401, 'Unauthorized. Please login.');
        }
        if (!Auth::user()->hasAnalyticsAccess()) {
            abort(403, 'Access denied. You do not have permission to view analytics.');
        }
    }

    private function checkAdminAccess(): void
    {
        if (!Auth::check()) {
            abort(401, 'Unauthorized. Please login.');
        }
        if (!Auth::user()->isAdmin()) {
            abort(403, 'Admin access required.');
        }
    }

    public function index()
    {
        $this->checkAnalyticsAccess();
        return view('analytics.dashboard');
    }

    /**
     * Get dashboard summary with daily trend
     */
    public function getDashboardSummary(Request $request): JsonResponse
    {
        $this->checkAnalyticsAccess();
        
        $days = (int) $request->get('days', 30);
        $endDate = now();
        $startDate = now()->subDays($days);

        // Get daily revenue trend
        $dailyRevenue = $this->revenueRepo->getDailyRevenue($startDate, $endDate);
        
        // Calculate summary
        $summary = [
            'total_revenue' => $dailyRevenue->sum('revenue'),
            'total_orders' => $dailyRevenue->sum('orders'),
            'avg_order_value' => $dailyRevenue->avg('avg_order_value') ?? 0,
            'total_customers' => $dailyRevenue->sum('unique_customers') ?: $this->getUniqueCustomers($startDate, $endDate),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'daily_trend' => $dailyRevenue,
            ],
            'period' => [
                'start' => $startDate->toDateString(),
                'end' => $endDate->toDateString(),
                'days' => $days,
            ],
        ]);
    }

    /**
     * Get revenue metrics with payment methods
     */
    public function getRevenueMetrics(Request $request): JsonResponse
    {
        $this->checkAnalyticsAccess();
        
        $days = (int) $request->get('days', 30);
        $endDate = now();
        $startDate = now()->subDays($days);

        $metrics = $this->revenueRepo->getRevenueMetrics($startDate, $endDate);
        
        // Add payment methods
        $metrics['payment_methods'] = $this->revenueRepo->getRevenueByPaymentMethod($startDate, $endDate);

        return response()->json([
            'success' => true,
            'data' => $metrics,
        ]);
    }

    /**
     * Get customer analytics
     */
    public function getCustomerAnalytics(Request $request): JsonResponse
    {
        $this->checkAnalyticsAccess();
        
        $days = (int) $request->get('days', 30);
        $limit = (int) $request->get('limit', 10);
        $endDate = now();
        $startDate = now()->subDays($days);

        $isAdmin = Auth::user()->isAdmin();

        $data = [
            'top_ltv_customers' => $this->customerRepo->getTopCustomersByLTV($limit)->map(function ($customer) use ($isAdmin) {
                if (!$isAdmin) {
                    $customer->email = $this->maskEmail($customer->email);
                }
                return $customer;
            }),
            'new_vs_returning' => $this->customerRepo->getNewVsReturningCustomers($startDate, $endDate),
            'retention_rate' => $this->customerRepo->getMonthlyRetentionRate(6),
        ];

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get product analytics
     */
    public function getProductAnalytics(Request $request): JsonResponse
    {
        $this->checkAnalyticsAccess();
        
        $days = (int) $request->get('days', 30);
        $limit = (int) $request->get('limit', 10);
        $endDate = now()->endOfDay(); // Include full day to capture all orders
        $startDate = now()->subDays($days)->startOfDay();

        $data = [
            'top_selling' => $this->productRepo->getTopSellingProducts($startDate, $endDate, $limit),
            'category_share' => $this->productRepo->getCategoryRevenueShare($startDate, $endDate),
            'declining_sales' => $this->productRepo->getProductsWithDecliningSales(3, 10),
        ];

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Export reports - ADMIN ONLY
     */
    public function exportReport(Request $request)
    {
        // Only admin can export
        if (!Auth::user()->isAdmin()) {
            abort(403, 'Export is restricted to administrators only.');
        }

        $type = $request->get('type', 'revenue');
        
        // Date range for reports that need it
        $startDate = $request->get('start_date') 
            ? Carbon::parse($request->get('start_date')) 
            : now()->subDays(30);
        $endDate = $request->get('end_date') 
            ? Carbon::parse($request->get('end_date')) 
            : now();

        // Managers limited to 1 year for exports
        if (Auth::user()->isManager()) {
            if ($startDate->diffInDays($endDate) > 365) {
                abort(403, 'Export date range too large. Maximum allowed is 365 days.');
            }
        }

        return match($type) {
            'revenue' => $this->exportService->exportRevenueReport($startDate, $endDate),
            'customer-ltv' => $this->exportService->exportCustomerLTVReport(),
            'product-sales' => $this->exportService->exportProductSalesReport($startDate, $endDate),
            default => $this->exportService->exportRevenueReport($startDate, $endDate),
        };
    }

    private function getUniqueCustomers(Carbon $startDate, Carbon $endDate): int
    {
        return \App\Models\Order::whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->distinct('customer_id')
            ->count('customer_id');
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        $name = $parts[0];
        $domain = $parts[1] ?? '';
        $maskedName = substr($name, 0, 2) . str_repeat('*', max(0, strlen($name) - 2));
        return $maskedName . '@' . $domain;
    }
}
