<?php

namespace Tests\Feature\Inventory;

use App\Enums\InventoryMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): InventoryService
    {
        return app(InventoryService::class);
    }

    private function inventoryOf(ProductVariant $variant): Inventory
    {
        return Inventory::query()->where('product_variant_id', $variant->id)->firstOrFail();
    }

    public function test_restock_increases_on_hand_and_records_a_movement(): void
    {
        $variant = ProductVariant::factory()->create();
        $actor = User::factory()->create();

        $inventory = $this->service()->adjust($variant, 5, InventoryMovementType::Restock, $actor, 'Barang masuk');

        $this->assertSame(15, $inventory->on_hand_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'restock',
            'quantity' => 5,
            'on_hand_after' => 15,
            'reserved_after' => 0,
            'actor_id' => $actor->id,
        ]);
    }

    public function test_adjustment_cannot_go_below_reserved_stock(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();
        $this->service()->reserve($variant, 6);

        try {
            $this->service()->adjust($variant, -5, InventoryMovementType::Adjustment);
            $this->fail('Adjustment should have been refused.');
        } catch (ValidationException) {
            $this->assertSame(10, $this->inventoryOf($variant)->on_hand_quantity);
        }

        $this->service()->adjust($variant, -4, InventoryMovementType::Adjustment);

        $this->assertSame(6, $this->inventoryOf($variant)->on_hand_quantity);
    }

    public function test_reserve_reduces_available_stock(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();

        $inventory = $this->service()->reserve($variant, 4);

        $this->assertSame(4, $inventory->reserved_quantity);
        $this->assertSame(6, $inventory->availableQuantity());
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'reserve',
            'quantity' => 4,
            'on_hand_after' => 10,
            'reserved_after' => 4,
        ]);
    }

    public function test_reserve_cannot_exceed_available_stock(): void
    {
        $variant = ProductVariant::factory()->stock(3)->create();
        $this->service()->reserve($variant, 2);

        try {
            $this->service()->reserve($variant, 2);
            $this->fail('Reservation should have been refused.');
        } catch (InsufficientStockException) {
            $inventory = $this->inventoryOf($variant);

            $this->assertSame(2, $inventory->reserved_quantity);
            $this->assertSame(1, $inventory->availableQuantity());
            $this->assertDatabaseCount('inventory_movements', 1);
        }

        $this->service()->reserve($variant, 1);

        $this->assertSame(0, $this->inventoryOf($variant)->availableQuantity());
    }

    public function test_release_returns_reserved_stock(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();
        $this->service()->reserve($variant, 4);

        $inventory = $this->service()->release($variant, 3);

        $this->assertSame(1, $inventory->reserved_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'release',
            'quantity' => -3,
            'reserved_after' => 1,
        ]);
    }

    public function test_release_cannot_exceed_reserved_stock(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();
        $this->service()->reserve($variant, 2);

        $this->expectException(DomainException::class);

        $this->service()->release($variant, 3);
    }

    public function test_fulfill_reduces_on_hand_and_reserved_together(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();
        $this->service()->reserve($variant, 4);

        $inventory = $this->service()->fulfill($variant, 3);

        $this->assertSame(7, $inventory->on_hand_quantity);
        $this->assertSame(1, $inventory->reserved_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'type' => 'sale',
            'quantity' => -3,
            'on_hand_after' => 7,
            'reserved_after' => 1,
        ]);
    }

    public function test_fulfill_cannot_exceed_reserved_stock(): void
    {
        $variant = ProductVariant::factory()->stock(10)->create();
        $this->service()->reserve($variant, 2);

        $this->expectException(DomainException::class);

        $this->service()->fulfill($variant, 3);
    }

    public function test_database_refuses_reserved_stock_above_on_hand(): void
    {
        $variant = ProductVariant::factory()->stock(5)->create();

        $this->expectException(QueryException::class);

        DB::table('inventory')
            ->where('product_variant_id', $variant->id)
            ->update(['reserved_quantity' => 9]);
    }
}
