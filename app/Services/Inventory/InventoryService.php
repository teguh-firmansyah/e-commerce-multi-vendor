<?php

namespace App\Services\Inventory;

use App\Enums\InventoryMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class InventoryService
{
    public function initialize(ProductVariant $variant, int $quantity, ?User $actor = null): Inventory
    {
        return DB::transaction(function () use ($variant, $quantity, $actor): Inventory {
            $inventory = $variant->inventory()->forceCreate([
                'on_hand_quantity' => max(0, $quantity),
                'reserved_quantity' => 0,
                'low_stock_threshold' => 5,
            ]);

            $this->record($inventory, InventoryMovementType::Initial, max(0, $quantity), $actor);

            return $inventory;
        });
    }

    public function adjust(
        ProductVariant $variant,
        int $delta,
        InventoryMovementType $type,
        ?User $actor = null,
        ?string $note = null,
        ?Model $reference = null,
    ): Inventory {
        return DB::transaction(function () use ($variant, $delta, $type, $actor, $note, $reference): Inventory {
            $inventory = $this->lock($variant);
            $newOnHand = $inventory->on_hand_quantity + $delta;

            if ($newOnHand < 0 || $newOnHand < $inventory->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok tidak boleh kurang dari jumlah yang sedang dipesan.',
                ]);
            }

            $inventory->on_hand_quantity = $newOnHand;
            $inventory->save();

            $this->record($inventory, $type, $delta, $actor, $note, $reference);

            return $inventory;
        });
    }

    public function reserve(ProductVariant $variant, int $quantity, ?Model $reference = null): Inventory
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($variant, $quantity, $reference): Inventory {
            $updated = Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->whereRaw('CAST(on_hand_quantity AS SIGNED) - CAST(reserved_quantity AS SIGNED) >= ?', [$quantity])
                ->increment('reserved_quantity', $quantity);

            if ($updated === 0) {
                throw new InsufficientStockException($variant->id);
            }

            $inventory = $this->lock($variant);

            $this->record($inventory, InventoryMovementType::Reserve, $quantity, null, null, $reference);

            return $inventory;
        });
    }

    public function release(ProductVariant $variant, int $quantity, ?Model $reference = null): Inventory
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($variant, $quantity, $reference): Inventory {
            $updated = Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->where('reserved_quantity', '>=', $quantity)
                ->decrement('reserved_quantity', $quantity);

            if ($updated === 0) {
                throw new DomainException('Jumlah yang dilepas melebihi stok yang sedang dipesan.');
            }

            $inventory = $this->lock($variant);

            $this->record($inventory, InventoryMovementType::Release, -$quantity, null, null, $reference);

            return $inventory;
        });
    }

    public function fulfill(ProductVariant $variant, int $quantity, ?Model $reference = null): Inventory
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($variant, $quantity, $reference): Inventory {
            $updated = Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->where('reserved_quantity', '>=', $quantity)
                ->decrement('reserved_quantity', $quantity);

            if ($updated === 0) {
                throw new DomainException('Jumlah yang dikirim melebihi stok yang sedang dipesan.');
            }

            Inventory::query()
                ->where('product_variant_id', $variant->id)
                ->decrement('on_hand_quantity', $quantity);

            $inventory = $this->lock($variant);

            $this->record($inventory, InventoryMovementType::Sale, -$quantity, null, null, $reference);

            return $inventory;
        });
    }

    private function lock(ProductVariant $variant): Inventory
    {
        return Inventory::query()
            ->where('product_variant_id', $variant->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Jumlah harus lebih dari nol.');
        }
    }

    private function record(
        Inventory $inventory,
        InventoryMovementType $type,
        int $quantity,
        ?User $actor = null,
        ?string $note = null,
        ?Model $reference = null,
    ): void {
        InventoryMovement::query()->create([
            'product_variant_id' => $inventory->product_variant_id,
            'type' => $type,
            'quantity' => $quantity,
            'on_hand_after' => $inventory->on_hand_quantity,
            'reserved_after' => $inventory->reserved_quantity,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference === null ? null : (int) $reference->getKey(),
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);
    }
}
