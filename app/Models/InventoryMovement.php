<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_variant_id
 * @property InventoryMovementType $type
 * @property int $quantity
 * @property int $on_hand_after
 * @property int $reserved_after
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $actor_id
 * @property string|null $note
 * @property CarbonInterface|null $created_at
 */
#[Fillable([
    'product_variant_id',
    'type',
    'quantity',
    'on_hand_after',
    'reserved_after',
    'reference_type',
    'reference_id',
    'actor_id',
    'note',
])]
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => InventoryMovementType::class,
            'quantity' => 'integer',
            'on_hand_after' => 'integer',
            'reserved_after' => 'integer',
        ];
    }
}
