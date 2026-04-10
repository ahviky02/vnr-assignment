<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $subtotal = $this->faker->randomFloat(2, 50, 5000);
        $taxRate = $this->faker->randomFloat(2, 0.05, 0.20);
        $taxAmount = round($subtotal * $taxRate, 2);
        $shippingCost = $this->faker->randomFloat(2, 0, 50);
        $discountAmount = $this->faker->boolean(30) ? round($subtotal * $this->faker->randomFloat(2, 0.05, 0.20), 2) : 0;
        $totalAmount = round($subtotal + $taxAmount + $shippingCost - $discountAmount, 2);
        
        $status = $this->faker->randomElement(['pending', 'processing', 'shipped', 'delivered', 'cancelled']);
        $paymentStatus = match($status) {
            'cancelled' => $this->faker->randomElement(['pending', 'refunded']),
            'delivered', 'shipped' => 'paid',
            default => $this->faker->randomElement(['pending', 'paid', 'partial']),
        };

        $orderedAt = $this->faker->dateTimeBetween('-3 years', 'now');
        
        return [
            'order_number' => 'ORD-' . strtoupper(uniqid()),
            'customer_id' => Customer::factory(),
            'user_id' => $this->faker->boolean(20) ? User::factory() : null,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'shipping_cost' => $shippingCost,
            'total_amount' => $totalAmount,
            'currency' => 'USD',
            'shipping_method' => $this->faker->randomElement(['standard', 'express', 'overnight', 'free']),
            'shipping_address' => $this->faker->address(),
            'tracking_number' => $status !== 'pending' ? 'TRK' . $this->faker->numerify('##########') : null,
            'ordered_at' => $orderedAt,
            'shipped_at' => in_array($status, ['shipped', 'delivered']) ? 
                (clone $orderedAt)->modify('+' . $this->faker->numberBetween(1, 3) . ' days') : null,
            'delivered_at' => $status === 'delivered' ? 
                (clone $orderedAt)->modify('+' . $this->faker->numberBetween(3, 10) . ' days') : null,
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'cancelled',
            'payment_status' => 'refunded',
        ]);
    }

    public function atDate(\DateTimeInterface $date): static
    {
        return $this->state(fn (array $attributes) => [
            'ordered_at' => $date,
        ]);
    }
}
