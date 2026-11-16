<?php

namespace Tests\Feature\Seller;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/seller/products')->assertRedirect(route('login'));
    }

    public function test_customers_pending_shop_owners_and_admins_cannot_open_the_product_area(): void
    {
        $this->actingAs(User::factory()->create())->get('/seller/products')->assertForbidden();
        $this->actingAs(Shop::factory()->create()->user)->get('/seller/products')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/seller/products')->assertForbidden();
    }

    public function test_approved_sellers_can_open_the_product_area(): void
    {
        $this->actingAs(Shop::factory()->approved()->create()->user)
            ->get('/seller/products')
            ->assertOk();
    }

    public function test_sellers_cannot_touch_products_of_other_shops(): void
    {
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->for($product)->create();
        $seller = Shop::factory()->approved()->create()->user;

        $this->actingAs($seller)->get("/seller/products/{$product->id}/edit")->assertForbidden();
        $this->actingAs($seller)->patch("/seller/products/{$product->id}", [])->assertForbidden();
        $this->actingAs($seller)
            ->post("/seller/products/{$product->id}/status", ['status' => 'archived'])
            ->assertForbidden();
        $this->actingAs($seller)
            ->post("/seller/products/{$product->id}/variants/{$variant->id}/stock", [
                'type' => 'restock',
                'quantity' => 5,
            ])
            ->assertForbidden();

        $this->assertSame(
            10,
            Inventory::query()->where('product_variant_id', $variant->id)->firstOrFail()->on_hand_quantity,
        );
    }

    public function test_a_variant_must_belong_to_the_product_in_the_url(): void
    {
        $shop = Shop::factory()->approved()->create();
        $product = Product::factory()->for($shop)->create();
        $foreignVariant = ProductVariant::factory()->create();

        $this->actingAs($shop->user)
            ->post("/seller/products/{$product->id}/variants/{$foreignVariant->id}/stock", [
                'type' => 'restock',
                'quantity' => 5,
            ])
            ->assertNotFound();
    }
}
