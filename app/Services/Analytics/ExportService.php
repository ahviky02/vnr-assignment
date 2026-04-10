<?php

namespace App\Services\Analytics;

use App\Repositories\Analytics\RevenueAnalyticsRepository;
use App\Repositories\Analytics\AdvancedCustomerAnalyticsRepository;
use App\Repositories\Analytics\AdvancedProductAnalyticsRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    protected RevenueAnalyticsRepository $revenueRepo;
    protected AdvancedCustomerAnalyticsRepository $customerRepo;
    protected AdvancedProductAnalyticsRepository $productRepo;

    public function __construct(
        RevenueAnalyticsRepository $revenueRepo,
        AdvancedCustomerAnalyticsRepository $customerRepo,
        AdvancedProductAnalyticsRepository $productRepo
    ) {
        $this->revenueRepo = $revenueRepo;
        $this->customerRepo = $customerRepo;
        $this->productRepo = $productRepo;
    }

    /**
     * Export Revenue Report as Excel (XLSX format)
     */
    public function exportRevenueReport(Carbon $startDate, Carbon $endDate): StreamedResponse
    {
        $filename = 'Revenue_Report_' . $startDate->format('Y-m-d') . '_to_' . $endDate->format('Y-m-d') . '.xlsx';

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ];

        $callback = function () use ($startDate, $endDate) {
            // Create Excel XML format (SpreadsheetML)
            $xml = $this->generateExcelXML($startDate, $endDate);
            echo $xml;
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Generate Excel 2003 XML format (compatible with all Excel versions)
     */
    private function generateExcelXML(Carbon $startDate, Carbon $endDate): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<?mso-application progid="Excel.Sheet"?>';
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        $xml .= '<Styles>';
        $xml .= '<Style ss:ID="header"><Font ss:Bold="1" ss:Size="12"/><Interior ss:Color="#667eea" ss:Pattern="Solid"/><Font ss:Color="#FFFFFF"/></Style>';
        $xml .= '<Style ss:ID="title"><Font ss:Bold="1" ss:Size="14"/></Style>';
        $xml .= '<Style ss:ID="currency"><NumberFormat ss:Format="&quot;₹&quot;#,##0"/></Style>';
        $xml .= '<Style ss:ID="number"><NumberFormat ss:Format="#,#0"/></Style>';
        $xml .= '</Styles>';
        
        // Summary Sheet
        $xml .= '<Worksheet ss:Name="Summary">';
        $xml .= '<Table>';
        $xml .= '<Row><Cell ss:StyleID="title"><Data ss:Type="String">Revenue Report</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Period: ' . $startDate->format('M d, Y') . ' to ' . $endDate->format('M d, Y') . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Generated: ' . now()->format('Y-m-d H:i:s') . '</Data></Cell></Row>';
        $xml .= '<Row/>';
        
        // Get summary data
        $summary = DB::table('orders')
            ->whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('SUM(total_amount) as total_revenue'),
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('AVG(total_amount) as avg_order_value'),
                DB::raw('SUM(tax_amount) as total_tax'),
                DB::raw('SUM(shipping_cost) as total_shipping'),
                DB::raw('SUM(discount_amount) as total_discounts')
            )
            ->first();
        
        $xml .= '<Row><Cell ss:StyleID="header"><Data ss:Type="String">Metric</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Value</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Total Revenue</Data></Cell><Cell ss:StyleID="currency"><Data ss:Type="Number">' . ($summary->total_revenue ?? 0) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Total Orders</Data></Cell><Cell ss:StyleID="number"><Data ss:Type="Number">' . ($summary->total_orders ?? 0) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Average Order Value</Data></Cell><Cell ss:StyleID="currency"><Data ss:Type="Number">' . round($summary->avg_order_value ?? 0, 2) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Total Tax</Data></Cell><Cell ss:StyleID="currency"><Data ss:Type="Number">' . ($summary->total_tax ?? 0) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Total Shipping</Data></Cell><Cell ss:StyleID="currency"><Data ss:Type="Number">' . ($summary->total_shipping ?? 0) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell><Data ss:Type="String">Total Discounts</Data></Cell><Cell ss:StyleID="currency"><Data ss:Type="Number">' . ($summary->total_discounts ?? 0) . '</Data></Cell></Row>';
        
        $xml .= '</Table></Worksheet>';
        
        // Daily Breakdown Sheet
        $xml .= '<Worksheet ss:Name="Daily Breakdown">';
        $xml .= '<Table>';
        $xml .= '<Row>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Date</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Orders</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Revenue</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Tax</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Shipping</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Discount</Data></Cell>';
        $xml .= '</Row>';
        
        DB::table('orders')
            ->whereBetween('ordered_at', [$startDate, $endDate])
            ->where('status', '!=', 'cancelled')
            ->select(
                DB::raw('DATE(ordered_at) as date'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(total_amount) as revenue'),
                DB::raw('SUM(tax_amount) as tax'),
                DB::raw('SUM(shipping_cost) as shipping'),
                DB::raw('SUM(discount_amount) as discount')
            )
            ->groupBy(DB::raw('DATE(ordered_at)'))
            ->orderBy('date')
            ->chunk(500, function ($rows) use (&$xml) {
                foreach ($rows as $row) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . $row->date . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="number"><Data ss:Type="Number">' . $row->orders . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->revenue . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->tax . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->shipping . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->discount . '</Data></Cell>';
                    $xml .= '</Row>';
                }
            });
        
        $xml .= '</Table></Worksheet>';
        
        // Payment Methods Sheet
        $xml .= '<Worksheet ss:Name="Payment Methods">';
        $xml .= '<Table>';
        $xml .= '<Row>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Method</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Transactions</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Revenue</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Fees</Data></Cell>';
        $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Net Revenue</Data></Cell>';
        $xml .= '</Row>';
        
        DB::table('payments')
            ->whereBetween('paid_at', [$startDate, $endDate])
            ->where('status', 'completed')
            ->select(
                'payment_method',
                DB::raw('COUNT(*) as transaction_count'),
                DB::raw('SUM(amount) as total_revenue'),
                DB::raw('SUM(processing_fee) as total_fees')
            )
            ->groupBy('payment_method')
            ->orderByDesc('total_revenue')
            ->chunk(100, function ($rows) use (&$xml) {
                foreach ($rows as $row) {
                    $xml .= '<Row>';
                    $xml .= '<Cell><Data ss:Type="String">' . ucfirst(str_replace('_', ' ', $row->payment_method)) . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="number"><Data ss:Type="Number">' . $row->transaction_count . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->total_revenue . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->total_fees . '</Data></Cell>';
                    $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . ($row->total_revenue - $row->total_fees) . '</Data></Cell>';
                    $xml .= '</Row>';
                }
            });
        
        $xml .= '</Table></Worksheet>';
        $xml .= '</Workbook>';
        
        return $xml;
    }

    /**
     * Export Customer LTV Report as Excel
     */
    public function exportCustomerLTVReport(): StreamedResponse
    {
        $filename = 'Customer_LTV_Report_' . now()->format('Y-m-d') . '.xlsx';

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ];

        $callback = function () {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<?mso-application progid="Excel.Sheet"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
            $xml .= '<Styles>';
            $xml .= '<Style ss:ID="header"><Font ss:Bold="1"/><Interior ss:Color="#764ba2" ss:Pattern="Solid"/><Font ss:Color="#FFFFFF"/></Style>';
            $xml .= '<Style ss:ID="currency"><NumberFormat ss:Format="&quot;₹&quot;#,##0"/></Style>';
            $xml .= '<Style ss:ID="number"><NumberFormat ss:Format="#,#0"/></Style>';
            $xml .= '</Styles>';
            $xml .= '<Worksheet ss:Name="Customer LTV">';
            $xml .= '<Table>';
            $xml .= '<Row>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Rank</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Customer</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Email</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Type</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Orders</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Lifetime Value</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Avg Order Value</Data></Cell>';
            $xml .= '</Row>';
            
            $rank = 1;
            
            DB::table('customers')
                ->join('orders', 'customers.id', '=', 'orders.customer_id')
                ->where('orders.status', '!=', 'cancelled')
                ->select(
                    'customers.first_name',
                    'customers.last_name',
                    'customers.email',
                    'customers.customer_type',
                    DB::raw('COUNT(orders.id) as total_orders'),
                    DB::raw('SUM(orders.total_amount) as lifetime_value'),
                    DB::raw('AVG(orders.total_amount) as avg_order_value')
                )
                ->groupBy('customers.id', 'customers.first_name', 'customers.last_name', 'customers.email', 'customers.customer_type')
                ->orderByDesc('lifetime_value')
                ->chunk(1000, function ($customers) use (&$xml, &$rank) {
                    foreach ($customers as $c) {
                        $xml .= '<Row>';
                        $xml .= '<Cell><Data ss:Type="Number">' . $rank++ . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . $c->first_name . ' ' . $c->last_name . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . $c->email . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . ucfirst($c->customer_type) . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="number"><Data ss:Type="Number">' . $c->total_orders . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $c->lifetime_value . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . round($c->avg_order_value, 2) . '</Data></Cell>';
                        $xml .= '</Row>';
                    }
                });
            
            $xml .= '</Table></Worksheet></Workbook>';
            echo $xml;
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Product Sales Report as Excel
     */
    public function exportProductSalesReport(Carbon $startDate, Carbon $endDate): StreamedResponse
    {
        $filename = 'Product_Sales_Report_' . $startDate->format('Y-m-d') . '_to_' . $endDate->format('Y-m-d') . '.xlsx';

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'max-age=0',
        ];

        $callback = function () use ($startDate, $endDate) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $xml .= '<?mso-application progid="Excel.Sheet"?>';
            $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
            $xml .= '<Styles>';
            $xml .= '<Style ss:ID="header"><Font ss:Bold="1"/><Interior ss:Color="#10b981" ss:Pattern="Solid"/><Font ss:Color="#FFFFFF"/></Style>';
            $xml .= '<Style ss:ID="currency"><NumberFormat ss:Format="&quot;₹&quot;#,##0"/></Style>';
            $xml .= '<Style ss:ID="number"><NumberFormat ss:Format="#,#0"/></Style>';
            $xml .= '</Styles>';
            
            // Category Summary
            $xml .= '<Worksheet ss:Name="Category Summary">';
            $xml .= '<Table>';
            $xml .= '<Row>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Category</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Units Sold</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Revenue</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Profit</Data></Cell>';
            $xml .= '</Row>';
            
            DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->join('categories', 'products.category_id', '=', 'categories.id')
                ->whereBetween('orders.ordered_at', [$startDate, $endDate])
                ->where('orders.status', '!=', 'cancelled')
                ->select(
                    'categories.name as category_name',
                    DB::raw('SUM(order_items.quantity) as units_sold'),
                    DB::raw('SUM(order_items.total_price) as revenue'),
                    DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit')
                )
                ->groupBy('categories.id', 'categories.name')
                ->orderByDesc('revenue')
                ->chunk(100, function ($rows) use (&$xml) {
                    foreach ($rows as $row) {
                        $xml .= '<Row>';
                        $xml .= '<Cell><Data ss:Type="String">' . $row->category_name . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="number"><Data ss:Type="Number">' . $row->units_sold . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->revenue . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $row->profit . '</Data></Cell>';
                        $xml .= '</Row>';
                    }
                });
            
            $xml .= '</Table></Worksheet>';
            
            // Product Details
            $xml .= '<Worksheet ss:Name="Product Details">';
            $xml .= '<Table>';
            $xml .= '<Row>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Rank</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Product</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">SKU</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Category</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Units Sold</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Revenue</Data></Cell>';
            $xml .= '<Cell ss:StyleID="header"><Data ss:Type="String">Profit</Data></Cell>';
            $xml .= '</Row>';
            
            $rank = 1;
            
            DB::table('order_items')
                ->join('orders', 'order_items.order_id', '=', 'orders.id')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->join('categories', 'products.category_id', '=', 'categories.id')
                ->whereBetween('orders.ordered_at', [$startDate, $endDate])
                ->where('orders.status', '!=', 'cancelled')
                ->select(
                    'order_items.product_name',
                    'order_items.product_sku',
                    'categories.name as category_name',
                    DB::raw('SUM(order_items.quantity) as units_sold'),
                    DB::raw('SUM(order_items.total_price) as revenue'),
                    DB::raw('SUM((order_items.unit_price - COALESCE(order_items.unit_cost, 0)) * order_items.quantity) as profit')
                )
                ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.product_sku', 'categories.name')
                ->orderByDesc('units_sold')
                ->chunk(1000, function ($products) use (&$xml, &$rank) {
                    foreach ($products as $p) {
                        $xml .= '<Row>';
                        $xml .= '<Cell><Data ss:Type="Number">' . $rank++ . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . $p->product_name . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . $p->product_sku . '</Data></Cell>';
                        $xml .= '<Cell><Data ss:Type="String">' . $p->category_name . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="number"><Data ss:Type="Number">' . $p->units_sold . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $p->revenue . '</Data></Cell>';
                        $xml .= '<Cell ss:StyleID="currency"><Data ss:Type="Number">' . $p->profit . '</Data></Cell>';
                        $xml .= '</Row>';
                    }
                });
            
            $xml .= '</Table></Worksheet></Workbook>';
            echo $xml;
        };

        return response()->stream($callback, 200, $headers);
    }
}
