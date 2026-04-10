<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_product_performance', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->foreignId('category_id')->constrained('categories')->onDelete('cascade');
            
            // Sales Metrics
            $table->integer('units_sold')->default(0);
            $table->integer('orders_count')->default(0);
            $table->decimal('revenue', 15, 2)->default(0);
            $table->decimal('cost_of_goods', 15, 2)->default(0);
            $table->decimal('profit', 15, 2)->default(0);
            $table->decimal('discount_given', 12, 2)->default(0);
            
            // Inventory Metrics
            $table->integer('stock_level')->default(0);
            $table->integer('stock_out_count')->default(0);
            
            $table->timestamps();
            
            $table->unique(['date', 'product_id']);
            $table->index(['date', 'category_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_product_performance');
    }
};
