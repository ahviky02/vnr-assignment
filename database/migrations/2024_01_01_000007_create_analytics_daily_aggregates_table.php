<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_aggregates', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            
            // Sales Metrics
            $table->integer('total_orders')->default(0);
            $table->integer('total_order_items')->default(0);
            $table->decimal('total_revenue', 15, 2)->default(0);
            $table->decimal('total_subtotal', 15, 2)->default(0);
            $table->decimal('total_tax', 15, 2)->default(0);
            $table->decimal('total_discount', 15, 2)->default(0);
            $table->decimal('total_shipping', 15, 2)->default(0);
            $table->decimal('average_order_value', 12, 2)->default(0);
            
            // Payment Metrics
            $table->decimal('total_payments', 15, 2)->default(0);
            $table->integer('successful_payments')->default(0);
            $table->integer('failed_payments')->default(0);
            $table->decimal('total_processing_fees', 12, 2)->default(0);
            
            // Customer Metrics
            $table->integer('new_customers')->default(0);
            $table->integer('returning_customers')->default(0);
            $table->integer('unique_customer_orders')->default(0);
            
            // Product Metrics
            $table->integer('products_sold')->default(0);
            $table->decimal('total_cost_of_goods', 15, 2)->default(0);
            $table->decimal('gross_profit', 15, 2)->default(0);
            
            // Calculated Metrics
            $table->decimal('conversion_rate', 5, 4)->default(0);
            $table->timestamps();
            
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_aggregates');
    }
};
