<?php

namespace Tests\Feature\Seller;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function variantInput(array $overrides = []): array
    {
        return $overrides + [
            'sku' => 'KAOS-HTM-L',
            'name' => 'Hitam / L',
            'options' => [
                ['name' => 'Warna', 'value' => 'Hitam'],
                ['name' => 'Ukuran', 'value' => 'L'],
            ],
            'price' => 85000,
            'compare_at_price' => 100000,
            'weight_grams' => 250,
            'stock' => 20,
            'is_active' => true,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $variants
     * @return array<string, mixed>
     */
    private function payload(Category $category, ?array $variants = null): array
    {
        return [
            'category_id' => $category->id,
            'name' => 'Kaos Polos',
            'description' => 'Kaos katun',
            'variants' => $variants ?? [$this->variantInput()],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $variantOverrides
     * @return array<string, mixed>
     */
    private function updatePayload(Product $product, ProductVariant $variant, array $overrides = [], array $variantOverrides = []): array
    {
        return $overrides + [
            'category_id' => $product->category_id,
            'name' => $product->name,
            'description' => $product->description,
            'variants' => [array_merge([
                'id' => $variant->id,
                'name' => $variant->name,
                'price' => $variant->price,
                'compare_at_price' => null,
                'weight_grams' => $variant->weight_grams,
                'is_active' => $variant->is_active,
            ], $variantOverrides)],
        ];
    }

    public function test_seller_can_create_a_draft_product(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->create();

        $response = $this->actingAs($shop->user)->post('/seller/products', $this->payload($category));

        $product = Product::query()->firstOrFail();

        $response->assertRedirect(route('seller.products.edit', $product));
        $this->assertSame($shop->id, $product->shop_id);
        $this->assertSame(ProductStatus::Draft, $product->status);

        $variant = $product->variants()->firstOrFail();

        $this->assertSame('KAOS-HTM-L', $variant->sku);
        $this->assertSame(['Warna' => 'Hitam', 'Ukuran' => 'L'], $variant->options);
        $this->assertSame(20, (int) Inventory::query()->sum('on_hand_quantity'));
    }

    public function test_required_fields_are_validated(): void
    {
        $shop = Shop::factory()->approved()->create();

        $this->actingAs($shop->user)
            ->post('/seller/products', [])
            ->assertSessionHasErrors(['category_id', 'name', 'variants']);
    }

    public function test_compare_price_must_be_higher_than_the_price(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->create();

        $this->actingAs($shop->user)
            ->post('/seller/products', $this->payload($category, [
                $this->variantInput(['price' => 85000, 'compare_at_price' => 85000]),
            ]))
            ->assertSessionHasErrors('variants.0.compare_at_price');
    }

    public function test_sku_format_is_validated(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->create();

        $this->actingAs($shop->user)
            ->post('/seller/products', $this->payload($category, [
                $this->variantInput(['sku' => 'KAOS HITAM L']),
            ]))
            ->assertSessionHasErrors('variants.0.sku');
    }

    public function test_option_names_and_values_must_come_in_pairs(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->create();

        $this->actingAs($shop->user)
            ->post('/seller/products', $this->payload($category, [
                $this->variantInput(['options' => [['name' => 'Warna', 'value' => '']]]),
            ]))
            ->assertSessionHasErrors('variants.0.options.0.value');
    }

    public function test_inactive_categories_are_refused(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->inactive()->create();

        $this->actingAs($shop->user)
            ->post('/seller/products', $this->payload($category))
            ->assertSessionHasErrors('category_id');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_skus_already_used_on_the_platform_are_refused(): void
    {
        $shop = Shop::factory()->approved()->create();
        $category = Category::factory()->create();
        ProductVariant::factory()->create(['sku' => 'KAOS-HTM-L']);

        $this->actingAs($shop->user)
            ->post('/seller/products', $this->payload($category))
            ->assertSessionHasErrors('variants.0.sku');
    }

    public function test_seller_can_update_product_and_variant_but_not_the_sku(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create(['name' => 'Lama']);
        $variant = ProductVariant::factory()->for($product)->create(['price' => 50000, 'sku' => 'SKU-LAMA']);

        $this->actingAs($shop->user)
            ->patch("/seller/products/{$product->id}", $this->updatePayload(
                $product,
                $variant,
                ['name' => 'Baru'],
                ['name' => 'Varian Baru', 'price' => 60000, 'weight_grams' => 300],
            ))
            ->assertRedirect(route('seller.products.edit', $product));

        $this->assertSame('Baru', $product->fresh()->name);
        $this->assertSame(60000, $product->fresh()->min_price);

        $freshVariant = $variant->fresh();

        $this->assertSame('Varian Baru', $freshVariant->name);
        $this->assertSame(60000, $freshVariant->price);
        $this->assertSame(300, $freshVariant->weight_grams);
        $this->assertSame('SKU-LAMA', $freshVariant->sku);
    }

    public function test_price_changes_keep_an_active_product_active_but_content_changes_require_review(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->active()->for($shop)->create();
        $variant = ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->patch("/seller/products/{$product->id}", $this->updatePayload($product, $variant, [], ['price' => 70000]));

        $this->assertSame(ProductStatus::Active, $product->fresh()->status);

        $this->actingAs($shop->user)
            ->patch("/seller/products/{$product->id}", $this->updatePayload($product, $variant, ['name' => 'Nama Baru']));

        $this->assertSame(ProductStatus::PendingReview, $product->fresh()->status);
    }

    public function test_variants_of_other_products_cannot_be_updated(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        $foreignVariant = ProductVariant::factory()->create();

        $this->actingAs($shop->user)
            ->patch("/seller/products/{$product->id}", $this->updatePayload($product, $foreignVariant))
            ->assertSessionHasErrors('variants.0.id');
    }

    public function test_active_products_must_keep_at_least_one_active_variant(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->active()->for($shop)->create();
        $variant = ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->patch("/seller/products/{$product->id}", $this->updatePayload($product, $variant, [], ['is_active' => false]))
            ->assertSessionHasErrors('variants');

        $this->assertTrue($variant->fresh()->is_active);
    }

    public function test_seller_can_submit_a_draft_for_review(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/status", ['status' => 'pending_review'])
            ->assertRedirect();

        $this->assertSame(ProductStatus::PendingReview, $product->fresh()->status);
    }

    public function test_submitting_without_an_active_variant_is_refused(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        ProductVariant::factory()->for($product)->create(['is_active' => false]);

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/status", ['status' => 'pending_review'])
            ->assertSessionHasErrors('status');

        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
    }

    public function test_sellers_cannot_activate_their_own_products(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->pendingReview()->for($shop)->create();

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/status", ['status' => 'active'])
            ->assertSessionHasErrors('status');

        $this->assertSame(ProductStatus::PendingReview, $product->fresh()->status);
    }

    public function test_seller_can_archive_and_restore_a_product(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();

        $this->actingAs($shop->user)->post("/seller/products/{$product->id}/status", ['status' => 'archived']);
        $this->assertSame(ProductStatus::Archived, $product->fresh()->status);

        $this->actingAs($shop->user)->post("/seller/products/{$product->id}/status", ['status' => 'draft']);
        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
    }

    public function test_seller_can_restock_a_variant(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        $variant = ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/variants/{$variant->id}/stock", [
                'type' => 'restock',
                'quantity' => 5,
                'note' => 'Barang masuk',
            ])
            ->assertRedirect();

        $this->assertSame(
            15,
            Inventory::query()->where('product_variant_id', $variant->id)->firstOrFail()->on_hand_quantity,
        );
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'restock',
            'quantity' => 5,
            'actor_id' => $shop->user_id,
        ]);
    }

    public function test_adjustments_cannot_go_below_reserved_stock(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        $variant = ProductVariant::factory()->for($product)->stock(10)->create();
        app(InventoryService::class)->reserve($variant, 6);

        $url = "/seller/products/{$product->id}/variants/{$variant->id}/stock";

        $this->actingAs($shop->user)
            ->post($url, ['type' => 'adjustment', 'quantity' => -5])
            ->assertSessionHasErrors('quantity');

        $this->actingAs($shop->user)
            ->post($url, ['type' => 'adjustment', 'quantity' => -4])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            6,
            Inventory::query()->where('product_variant_id', $variant->id)->firstOrFail()->on_hand_quantity,
        );
    }

    public function test_restock_requires_a_positive_quantity(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        $variant = ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/variants/{$variant->id}/stock", [
                'type' => 'restock',
                'quantity' => -3,
            ])
            ->assertSessionHasErrors('quantity');
    }

    public function test_product_list_only_shows_the_own_shop_products(): void
    {
        $shop = Shop::factory()->approved()->create();
        Product::factory()->for($shop)->create();
        Product::factory()->create();

        $this->actingAs($shop->user)
            ->get('/seller/products')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Seller/Products/Index')
                ->has('products.data', 1));
    }

    public function test_edit_page_receives_variants_with_available_stock(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        ProductVariant::factory()->for($product)->create();

        $this->actingAs($shop->user)
            ->get("/seller/products/{$product->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Seller/Products/Edit')
                ->where('product.id', $product->id)
                ->where('variants.0.available', 10)
                ->has('categories'));
    }
}
