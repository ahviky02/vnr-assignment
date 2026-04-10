<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AnalyticsDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Starting Analytics Demo Data Seeding...');
        
        // Create admin and manager users
        $this->createUsers();
        
        // Create categories
        $this->command->info('Creating categories...');
        $categories = $this->createCategories();
        
        // Create customers (5,000 customers)
        $this->command->info('Creating 5,000 customers...');
        $customers = $this->createCustomers(5000);
        
        // Create products (500 products)
        $this->command->info('Creating 500 products...');
        $products = $this->createProducts($categories, 500);
        
        // Create 50,000 orders distributed over 3 years
        $this->command->info('Creating 50,000 orders (this may take a few minutes)...');
        $this->createOrdersWithItemsAndPayments($customers, $products, 50000);
        
        $this->command->info('Analytics Demo Data Seeding Completed!');
        $this->command->info('Admin: admin@example.com / password');
        $this->command->info('Manager: manager@example.com / password');
    }

    private function createUsers(): void
    {
        // Admin user
        User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        // Manager user
        User::create([
            'name' => 'Manager User',
            'email' => 'manager@example.com',
            'password' => Hash::make('password'),
            'role' => 'manager',
            'email_verified_at' => now(),
        ]);

        // Additional users
        User::factory(10)->create();
    }

    private function createCategories(): array
    {
        $categoryNames = [
            'Electronics' => ['Smartphones', 'Laptops', 'Accessories', 'Audio', 'Cameras'],
            'Clothing' => ['Men', 'Women', 'Kids', 'Shoes', 'Accessories'],
            'Home & Garden' => ['Furniture', 'Decor', 'Kitchen', 'Bedding', 'Garden'],
            'Sports' => ['Fitness', 'Outdoor', 'Team Sports', 'Water Sports', 'Cycling'],
            'Books' => ['Fiction', 'Non-Fiction', 'Educational', 'Comics', 'Magazines'],
            'Beauty' => ['Skincare', 'Makeup', 'Haircare', 'Fragrances', 'Tools'],
            'Toys' => ['Action Figures', 'Board Games', 'Puzzles', 'Dolls', 'Educational'],
            'Automotive' => ['Parts', 'Accessories', 'Tools', 'Care', 'Electronics'],
        ];

        $categoryIds = [];

        foreach ($categoryNames as $mainName => $subNames) {
            $mainCategory = Category::create([
                'name' => $mainName,
                'slug' => str()->slug($mainName),
                'description' => "Main category for {$mainName}",
                'is_active' => true,
            ]);
            $categoryIds[] = $mainCategory->id;

            foreach ($subNames as $subName) {
                $subCategory = Category::create([
                    'name' => $subName,
                    'slug' => str()->slug($mainName . '-' . $subName),
                    'description' => "{$subName} in {$mainName}",
                    'parent_id' => $mainCategory->id,
                    'is_active' => true,
                ]);
                $categoryIds[] = $subCategory->id;
            }
        }

        return $categoryIds;
    }

    private function createCustomers(int $count): array
    {
        $customers = [];
        $batchSize = 500;
        
        for ($i = 0; $i < $count; $i += $batchSize) {
            $batch = [];
            $batchCount = min($batchSize, $count - $i);
            
            for ($j = 0; $j < $batchCount; $j++) {
                $type = fake()->randomElement(['individual', 'business']);
                $createdAt = fake()->dateTimeBetween('-3 years', 'now');
                
                $batch[] = [
                    'first_name' => fake()->firstName(),
                    'last_name' => fake()->lastName(),
                    'email' => fake()->unique()->safeEmail(),
                    'phone' => fake()->phoneNumber(),
                    'company_name' => $type === 'business' ? fake()->company() : null,
                    'address' => fake()->streetAddress(),
                    'city' => fake()->city(),
                    'state' => fake()->state(),
                    'country' => fake()->country(),
                    'postal_code' => fake()->postcode(),
                    'customer_type' => $type,
                    'is_active' => true,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }
            
            DB::table('customers')->insert($batch);
            $this->command->info("Created " . ($i + $batchCount) . " customers...");
        }

        return Customer::pluck('id')->toArray();
    }

    private function createProducts(array $categoryIds, int $count): array
    {
        $products = [];
        $adjectives = ['Premium', 'Deluxe', 'Standard', 'Basic', 'Pro', 'Ultimate', 'Smart', 'Eco', 'Ultra', 'Max'];
        $nouns = ['Widget', 'Gadget', 'Device', 'Tool', 'Kit', 'System', 'Solution', 'Product', 'Item', 'Unit'];
        
        $batchSize = 100;
        
        for ($i = 0; $i < $count; $i += $batchSize) {
            $batch = [];
            $batchCount = min($batchSize, $count - $i);
            
            for ($j = 0; $j < $batchCount; $j++) {
                $basePrice = fake()->randomFloat(2, 10, 1000);
                $margin = fake()->randomFloat(2, 0.2, 0.6);
                $costPrice = round($basePrice * (1 - $margin), 2);
                
                $name = fake()->randomElement($adjectives) . ' ' . fake()->randomElement($nouns) . ' ' . fake()->randomNumber(3);
                
                $batch[] = [
                    'sku' => 'SKU-' . strtoupper(uniqid()),
                    'name' => $name,
                    'slug' => str()->slug($name) . '-' . uniqid(),
                    'description' => fake()->paragraphs(2, true),
                    'category_id' => fake()->randomElement($categoryIds),
                    'base_price' => $basePrice,
                    'cost_price' => $costPrice,
                    'stock_quantity' => fake()->numberBetween(0, 500),
                    'min_stock_level' => fake()->numberBetween(5, 20),
                    'status' => fake()->randomElement(['active', 'active', 'active', 'active', 'inactive', 'discontinued']),
                    'weight' => fake()->randomFloat(2, 0.1, 50),
                    'attributes' => json_encode([
                        'color' => fake()->safeColorName(),
                        'material' => fake()->randomElement(['Plastic', 'Metal', 'Wood', 'Glass', 'Composite']),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            
            DB::table('products')->insert($batch);
            $this->command->info("Created " . ($i + $batchCount) . " products...");
        }

        return Product::pluck('id')->toArray();
    }

    private function createOrdersWithItemsAndPayments(array $customerIds, array $productIds, int $count): void
    {
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $batchSize = 1000;
        
        // Distribute orders over 3 years with some seasonality
        $startDate = Carbon::now()->subYears(3);
        $endDate = Carbon::now();
        
        for ($i = 0; $i < $count; $i += $batchSize) {
            $currentBatch = min($batchSize, $count - $i);
            
            DB::transaction(function () use ($customerIds, $products, $currentBatch, $startDate, $endDate, $i) {
                $orders = [];
                $orderItems = [];
                $payments = [];
                
                for ($j = 0; $j < $currentBatch; $j++) {
                    // Create weighted random date (more recent orders)
                    $randomDays = $this->weightedRandomDays($startDate, $endDate);
                    $orderedAt = $startDate->copy()->addDays($randomDays);
                    
                    $customerId = fake()->randomElement($customerIds);
                    $status = $this->getWeightedStatus();
                    $paymentStatus = match($status) {
                        'cancelled' => fake()->randomElement(['pending', 'refunded']),
                        'delivered', 'shipped' => 'paid',
                        default => fake()->randomElement(['pending', 'paid', 'partial']),
                    };

                    // Generate order totals
                    $numItems = fake()->numberBetween(1, 5);
                    $subtotal = 0;
                    $totalCost = 0;
                    
                    $orderId = DB::table('orders')->insertGetId([
                        'order_number' => 'ORD-' . strtoupper(uniqid()),
                        'customer_id' => $customerId,
                        'user_id' => fake()->boolean(20) ? fake()->numberBetween(1, 12) : null,
                        'status' => $status,
                        'payment_status' => $paymentStatus,
                        'subtotal' => 0, // Will update later
                        'tax_amount' => 0,
                        'discount_amount' => 0,
                        'shipping_cost' => 0,
                        'total_amount' => 0,
                        'currency' => 'USD',
                        'shipping_method' => fake()->randomElement(['standard', 'express', 'overnight', 'free']),
                        'shipping_address' => fake()->address(),
                        'tracking_number' => in_array($status, ['shipped', 'delivered']) ? 'TRK' . fake()->numerify('##########') : null,
                        'ordered_at' => $orderedAt,
                        'shipped_at' => in_array($status, ['shipped', 'delivered']) ? 
                            $orderedAt->copy()->addDays(fake()->numberBetween(1, 3)) : null,
                        'delivered_at' => $status === 'delivered' ? 
                            $orderedAt->copy()->addDays(fake()->numberBetween(3, 10)) : null,
                        'created_at' => $orderedAt,
                        'updated_at' => $orderedAt,
                    ]);

                    // Create order items
                    $itemsCount = fake()->numberBetween(1, 5);
                    $orderSubtotal = 0;
                    $orderTax = 0;
                    $orderDiscount = 0;
                    
                    for ($k = 0; $k < $itemsCount; $k++) {
                        $product = $products->random();
                        $quantity = fake()->numberBetween(1, 10);
                        $unitPrice = $product->base_price;
                        $unitCost = $product->cost_price ?? ($unitPrice * 0.6);
                        $discount = fake()->boolean(20) ? round($unitPrice * fake()->randomFloat(2, 0.05, 0.15), 2) : 0;
                        $tax = round($unitPrice * 0.08, 2);
                        $itemTotal = round(($unitPrice * $quantity) + ($tax * $quantity) - ($discount * $quantity), 2);
                        
                        $orderItems[] = [
                            'order_id' => $orderId,
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_sku' => $product->sku,
                            'quantity' => $quantity,
                            'unit_price' => $unitPrice,
                            'unit_cost' => $unitCost,
                            'discount_amount' => $discount * $quantity,
                            'tax_amount' => $tax * $quantity,
                            'total_price' => $itemTotal,
                            'created_at' => $orderedAt,
                            'updated_at' => $orderedAt,
                        ];
                        
                        $orderSubtotal += $unitPrice * $quantity;
                        $orderTax += $tax * $quantity;
                        $orderDiscount += $discount * $quantity;
                    }
                    
                    $shippingCost = fake()->randomFloat(2, 0, 50);
                    $totalAmount = round($orderSubtotal + $orderTax + $shippingCost - $orderDiscount, 2);
                    
                    // Update order with calculated totals
                    DB::table('orders')->where('id', $orderId)->update([
                        'subtotal' => $orderSubtotal,
                        'tax_amount' => $orderTax,
                        'discount_amount' => $orderDiscount,
                        'shipping_cost' => $shippingCost,
                        'total_amount' => $totalAmount,
                    ]);

                    // Create payment for paid orders
                    if ($paymentStatus === 'paid' || $paymentStatus === 'partial') {
                        $paymentMethod = fake()->randomElement(['credit_card', 'debit_card', 'paypal', 'bank_transfer']);
                        $processingFee = match($paymentMethod) {
                            'credit_card', 'paypal' => round($totalAmount * 0.029 + 0.30, 2),
                            default => 0,
                        };
                        
                        $payments[] = [
                            'order_id' => $orderId,
                            'customer_id' => $customerId,
                            'transaction_id' => 'TXN-' . strtoupper(uniqid()),
                            'payment_method' => $paymentMethod,
                            'status' => 'completed',
                            'amount' => $totalAmount,
                            'currency' => 'USD',
                            'processing_fee' => $processingFee,
                            'gateway' => fake()->randomElement(['stripe', 'paypal', 'square']),
                            'paid_at' => $orderedAt->copy()->addHours(fake()->numberBetween(1, 24)),
                            'created_at' => $orderedAt,
                            'updated_at' => $orderedAt,
                        ];
                    }
                }

                // Bulk insert order items
                if (!empty($orderItems)) {
                    foreach (array_chunk($orderItems, 500) as $chunk) {
                        DB::table('order_items')->insert($chunk);
                    }
                }

                // Bulk insert payments
                if (!empty($payments)) {
                    foreach (array_chunk($payments, 500) as $chunk) {
                        DB::table('payments')->insert($chunk);
                    }
                }
            });
            
            $this->command->info("Created " . ($i + $currentBatch) . " orders...");
        }
    }

    /**
     * Generate weighted random days for order distribution
     * More weight to recent dates
     */
    private function weightedRandomDays(Carbon $startDate, Carbon $endDate): int
    {
        $totalDays = $startDate->diffInDays($endDate);
        
        // Use exponential distribution for more recent orders
        $random = mt_rand() / mt_getrandmax();
        $weighted = pow($random, 2); // Square to skew towards recent
        
        return (int) ($weighted * $totalDays);
    }

    /**
     * Get weighted order status for realistic distribution
     */
    private function getWeightedStatus(): string
    {
        $weights = [
            'delivered' => 65,
            'shipped' => 15,
            'processing' => 10,
            'pending' => 5,
            'cancelled' => 4,
            'refunded' => 1,
        ];
        
        $total = array_sum($weights);
        $random = mt_rand(1, $total);
        
        $current = 0;
        foreach ($weights as $status => $weight) {
            $current += $weight;
            if ($random <= $current) {
                return $status;
            }
        }
        
        return 'delivered';
    }
}