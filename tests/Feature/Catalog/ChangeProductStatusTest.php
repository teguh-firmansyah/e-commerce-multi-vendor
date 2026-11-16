<?php

namespace Tests\Feature\Catalog;

use App\Actions\Catalog\ChangeProductStatus;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ChangeProductStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_activate_a_pending_product_and_publish_it(): void
    {
        $product = Product::factory()->pendingReview()->create();

        $result = app(ChangeProductStatus::class)->execute(
            $product,
            ProductStatus::Active,
            User::factory()->admin()->create(),
        );

        $this->assertSame(ProductStatus::Active, $result->status);
        $this->assertNotNull($result->published_at);
    }

    public function test_sellers_cannot_activate_reject_or_block_products(): void
    {
        $product = Product::factory()->pendingReview()->create();
        $seller = $product->shop->user;

        foreach ([ProductStatus::Active, ProductStatus::Rejected, ProductStatus::Blocked] as $target) {
            try {
                app(ChangeProductStatus::class)->execute($product, $target, $seller, 'Alasan');
                $this->fail('Seller should not be allowed to set this status.');
            } catch (AuthorizationException) {
                $this->assertSame(ProductStatus::PendingReview, $product->fresh()->status);
            }
        }
    }

    public function test_rejecting_requires_a_reason(): void
    {
        $product = Product::factory()->pendingReview()->create();

        $this->expectException(ValidationException::class);

        app(ChangeProductStatus::class)->execute(
            $product,
            ProductStatus::Rejected,
            User::factory()->admin()->create(),
        );
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $product = Product::factory()->create();

        try {
            app(ChangeProductStatus::class)->execute(
                $product,
                ProductStatus::Active,
                User::factory()->admin()->create(),
            );
            $this->fail('Transition should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
            $this->assertSame(ProductStatus::Draft, $product->fresh()->status);
        }
    }
}
