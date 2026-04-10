<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        $product = Product::inRandomOrder()->first() ?? Product::factory()->create();
        $quantity = $this->faker->numberBetween(1, 10);
        $unitPrice = $product->base_price;
        $unitCost = $product->cost_price ?? ($unitPrice * 0.6);
        $discount = $this->faker->boolean(20) ? round($unitPrice * $this->faker->randomFloat(2, 0.05, 0.15), 2) : 0;
        $tax = round($unitPrice * 0.08, 2);
        $totalPrice = round(($unitPrice * $quantity) + ($tax * $quantity) - ($discount * $quantity), 2);
        
        return [
            'order_id' => Order::factory(),
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_sku' => $product->sku,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'unit_cost' => $unitCost,
            'discount_amount' => $discount * $quantity,
            'tax_amount' => $tax * $quantity,
            'total_price' => $totalPrice,
        ];
    }

    public function forOrder(Order $order): static
    {
        return $this->state(fn (array $attributes) => [
            'order_id' => $order->id,
        ]);
    }
}
