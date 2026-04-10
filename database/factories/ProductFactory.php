<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $basePrice = $this->faker->randomFloat(2, 10, 1000);
        $margin = $this->faker->randomFloat(2, 0.2, 0.6); // 20% to 60% margin
        $costPrice = round($basePrice * (1 - $margin), 2);
        
        $adjectives = ['Premium', 'Deluxe', 'Standard', 'Basic', 'Pro', 'Ultimate', 'Smart', 'Eco'];
        $nouns = ['Widget', 'Gadget', 'Device', 'Tool', 'Kit', 'System', 'Solution', 'Product'];
        $name = $this->faker->randomElement($adjectives) . ' ' . $this->faker->randomElement($nouns) . ' ' . $this->faker->randomNumber(3);
        
        return [
            'sku' => 'SKU-' . strtoupper(Str::random(8)),
            'name' => $name,
            'slug' => Str::slug($name) . '-' . $this->faker->unique()->randomNumber(5),
            'description' => $this->faker->paragraphs(2, true),
            'category_id' => Category::factory(),
            'base_price' => $basePrice,
            'cost_price' => $costPrice,
            'stock_quantity' => $this->faker->numberBetween(0, 500),
            'min_stock_level' => $this->faker->numberBetween(5, 20),
            'status' => $this->faker->randomElement(['active', 'active', 'active', 'active', 'inactive', 'discontinued']),
            'weight' => $this->faker->randomFloat(2, 0.1, 50),
            'attributes' => json_encode([
                'color' => $this->faker->safeColorName(),
                'material' => $this->faker->randomElement(['Plastic', 'Metal', 'Wood', 'Glass', 'Composite']),
                'warranty_months' => $this->faker->randomElement([6, 12, 24, 36]),
            ]),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
        ]);
    }

    public function lowStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_quantity' => $this->faker->numberBetween(0, 5),
            'min_stock_level' => 10,
        ]);
    }
}
