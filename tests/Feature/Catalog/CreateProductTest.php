<?php

namespace Tests\Feature\Catalog;

use App\Actions\Catalog\CreateProduct;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\Shop;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreateProductTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function variant(array $overrides = []): array
    {
        return $overrides + [
            'sku' => 'KAOS-HTM-L',
            'name' => 'Hitam / L',
            'options' => ['Warna' => 'Hitam', 'Ukuran' => 'L'],
            'price' => 85000,
            'compare_at_price' => 100000,
            'weight_grams' => 250,
            'stock' => 20,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function data(?Category $category = null): array
    {
        return [
            'category_id' => ($category ?? Category::factory()->create())->id,
            'name' => 'Kaos Polos',
            'description' => 'Kaos katun nyaman',
        ];
    }

    private function assertValidationFails(callable $callback, string $key): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());

            return;
        }

        $this->fail('ValidationException was not thrown.');
    }

    public function test_it_creates_a_draft_product_with_variants_and_stock(): void
    {
        $shop = Shop::factory()->approved()->create();

        $product = app(CreateProduct::class)->execute($shop, $this->data(), [
            $this->variant(),
            $this->variant([
                'sku' => 'KAOS-HTM-M',
                'name' => 'Hitam / M',
                'options' => ['Warna' => 'Hitam', 'Ukuran' => 'M'],
                'price' => 80000,
                'stock' => 5,
            ]),
        ], $shop->user);

        $this->assertSame(ProductStatus::Draft, $product->status);
        $this->assertSame($shop->id, $product->shop_id);
        $this->assertStringStartsWith('kaos-polos-', $product->slug);
        $this->assertSame(80000, $product->min_price);
        $this->assertSame(2, $product->variants()->count());
        $this->assertSame(25, (int) Inventory::query()->sum('on_hand_quantity'));
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_movements', [
            'type' => 'initial',
            'quantity' => 20,
            'actor_id' => $shop->user_id,
        ]);
    }

    public function test_a_simple_product_can_have_a_single_variant_without_options(): void
    {
        $shop = Shop::factory()->approved()->create();

        $product = app(CreateProduct::class)->execute($shop, $this->data(), [
            $this->variant(['options' => [], 'name' => 'Default']),
        ]);

        $this->assertSame(85000, $product->min_price);
        $this->assertSame([], $product->variants()->firstOrFail()->options);
    }

    public function test_at_least_one_variant_is_required(): void
    {
        $shop = Shop::factory()->approved()->create();

        $this->assertValidationFails(
            fn () => app(CreateProduct::class)->execute($shop, $this->data(), []),
            'variants',
        );

        $this->assertDatabaseCount('products', 0);
    }

    public function test_duplicate_option_combinations_are_refused_ignoring_case_and_order(): void
    {
        $shop = Shop::factory()->approved()->create();

        $this->assertValidationFails(
            fn () => app(CreateProduct::class)->execute($shop, $this->data(), [
                $this->variant(),
                $this->variant([
                    'sku' => 'KAOS-HTM-L2',
                    'options' => ['ukuran' => ' l ', 'warna' => 'HITAM'],
                ]),
            ]),
            'variants.1.options',
        );

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('inventory', 0);
    }

    public function test_duplicate_skus_in_the_same_input_are_refused(): void
    {
        $shop = Shop::factory()->approved()->create();

        $this->assertValidationFails(
            fn () => app(CreateProduct::class)->execute($shop, $this->data(), [
                $this->variant(),
                $this->variant([
                    'sku' => 'kaos-htm-l',
                    'options' => ['Warna' => 'Putih', 'Ukuran' => 'L'],
                ]),
            ]),
            'variants.1.sku',
        );

        $this->assertDatabaseCount('products', 0);
    }

    public function test_skus_are_unique_across_the_platform_even_when_deleted(): void
    {
        $shop = Shop::factory()->approved()->create();
        ProductVariant::factory()->create(['sku' => 'KAOS-HTM-L'])->delete();

        $this->assertValidationFails(
            fn () => app(CreateProduct::class)->execute($shop, $this->data(), [$this->variant()]),
            'variants.0.sku',
        );

        $this->assertDatabaseCount('products', 1);
    }

    public function test_shops_that_are_not_approved_cannot_create_products(): void
    {
        $shop = Shop::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(CreateProduct::class)->execute($shop, $this->data(), [$this->variant()]);
    }

    public function test_inactive_categories_are_refused(): void
    {
        $shop = Shop::factory()->approved()->create();
        $inactiveParent = Category::factory()->inactive()->create();
        $child = Category::factory()->childOf($inactiveParent)->create();

        $this->assertValidationFails(
            fn () => app(CreateProduct::class)->execute($shop, $this->data($child), [$this->variant()]),
            'category_id',
        );
    }

    public function test_option_hash_ignores_case_order_and_spacing(): void
    {
        $this->assertSame(
            ProductVariant::hashAttributes(['Warna' => 'Hitam', 'Ukuran' => 'L']),
            ProductVariant::hashAttributes([' ukuran ' => 'l', 'WARNA' => ' hitam ']),
        );

        $this->assertNotSame(
            ProductVariant::hashAttributes(['Warna' => 'Hitam']),
            ProductVariant::hashAttributes(['Warna' => 'Putih']),
        );
    }
}
