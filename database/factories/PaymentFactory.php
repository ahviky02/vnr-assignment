<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Order;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        $order = Order::inRandomOrder()->first() ?? Order::factory()->create();
        $status = $this->faker->randomElement(['completed', 'completed', 'completed', 'completed', 'failed', 'pending', 'refunded']);
        $paymentMethod = $this->faker->randomElement(['credit_card', 'debit_card', 'paypal', 'bank_transfer', 'cash']);
        
        $amount = $order->total_amount;
        $processingFee = match($paymentMethod) {
            'credit_card' => round($amount * 0.029 + 0.30, 2),
            'paypal' => round($amount * 0.029 + 0.30, 2),
            default => 0,
        };

        $paidAt = $status === 'completed' ? 
            $this->faker->dateTimeBetween($order->ordered_at, (clone $order->ordered_at)->modify('+3 days')) : 
            null;
        
        return [
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'transaction_id' => $status === 'completed' ? 'TXN-' . strtoupper(uniqid()) : null,
            'payment_method' => $paymentMethod,
            'status' => $status,
            'amount' => $amount,
            'currency' => $order->currency,
            'processing_fee' => $processingFee,
            'gateway' => $this->faker->randomElement(['stripe', 'paypal', 'square', 'manual']),
            'gateway_response' => $status === 'completed' ? json_encode(['id' => uniqid()]) : null,
            'notes' => $status === 'failed' ? $this->faker->sentence() : null,
            'paid_at' => $paidAt,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'completed',
            'transaction_id' => 'TXN-' . strtoupper(uniqid()),
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'failed',
            'transaction_id' => null,
            'paid_at' => null,
            'notes' => $this->faker->sentence(),
        ]);
    }
}
