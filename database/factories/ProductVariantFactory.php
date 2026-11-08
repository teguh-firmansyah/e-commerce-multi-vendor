<?php

namespace Database\Factories;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(function (ProductVariant $variant): void {
            $variant->inventory()->forceCreate([
                'on_hand_quantity' => 10,
                'reserved_quantity' => 0,
                'low_stock_threshold' => 5,
            ]);
        });
    }

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-????-####')),
            'name' => 'Default',
            'options' => [],
            'options_hash' => ProductVariant::hashAttributes([]),
            'price' => 50000,
            'compare_at_price' => null,
            'weight_grams' => 500,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function stock(int $quantity): static
    {
        return $this->afterCreating(function (ProductVariant $variant) use ($quantity): void {
            Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->update(['on_hand_quantity' => $quantity]);
        });
    }
}
