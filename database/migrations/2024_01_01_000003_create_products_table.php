<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->foreignId('category_id')->constrained('categories')->onDelete('restrict');
            $table->decimal('base_price', 12, 2);
            $table->decimal('cost_price', 12, 2)->nullable();
            $table->integer('stock_quantity')->default(0);
            $table->integer('min_stock_level')->default(0);
            $table->enum('status', ['active', 'inactive', 'discontinued'])->default('active');
            $table->decimal('weight', 8, 2)->nullable();
            $table->json('attributes')->nullable();
            $table->timestamps();
            
            $table->index('sku');
            $table->index('slug');
            $table->index('status');
            $table->index('category_id');
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
