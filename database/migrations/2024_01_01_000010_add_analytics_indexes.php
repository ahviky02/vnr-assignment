<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add composite index for category revenue share queries
        // This optimizes: WHERE ordered_at >= ? AND ordered_at <= ? AND status != 'cancelled'
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['ordered_at', 'status'], 'idx_orders_ordered_at_status');
        });

        // Add composite index for order_items joins with orders
        // This optimizes: JOIN orders ON order_items.order_id = orders.id
        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['order_id', 'product_id', 'total_price'], 'idx_order_items_order_product_revenue');
            $table->index(['order_id', 'quantity', 'total_price'], 'idx_order_items_order_qty_revenue');
        });

        // Add index for products category lookups
        Schema::table('products', function (Blueprint $table) {
            $table->index(['category_id', 'id'], 'idx_products_category_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_ordered_at_status');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('idx_order_items_order_product_revenue');
            $table->dropIndex('idx_order_items_order_qty_revenue');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('idx_products_category_id');
        });
    }
};
