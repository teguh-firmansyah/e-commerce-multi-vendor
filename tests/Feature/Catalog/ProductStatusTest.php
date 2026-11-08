<?php

namespace Tests\Feature\Catalog;

use App\Enums\ProductStatus;
use Tests\TestCase;

class ProductStatusTest extends TestCase
{
    public function test_only_active_products_are_purchasable(): void
    {
        foreach (ProductStatus::cases() as $status) {
            $this->assertSame($status === ProductStatus::Active, $status->isPurchasable());
        }
    }

    public function test_transitions_follow_the_moderation_flow(): void
    {
        $this->assertTrue(ProductStatus::Draft->canTransitionTo(ProductStatus::PendingReview));
        $this->assertTrue(ProductStatus::PendingReview->canTransitionTo(ProductStatus::Active));
        $this->assertTrue(ProductStatus::Active->canTransitionTo(ProductStatus::Blocked));
        $this->assertTrue(ProductStatus::Blocked->canTransitionTo(ProductStatus::Active));

        $this->assertFalse(ProductStatus::Draft->canTransitionTo(ProductStatus::Active));
        $this->assertFalse(ProductStatus::Rejected->canTransitionTo(ProductStatus::Active));
        $this->assertFalse(ProductStatus::Archived->canTransitionTo(ProductStatus::Active));
    }

    public function test_rejecting_or_blocking_requires_a_reason(): void
    {
        $this->assertTrue(ProductStatus::Rejected->requiresReason());
        $this->assertTrue(ProductStatus::Blocked->requiresReason());
        $this->assertFalse(ProductStatus::Active->requiresReason());
    }
}
