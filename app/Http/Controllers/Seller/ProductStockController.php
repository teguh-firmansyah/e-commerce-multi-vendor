<?php

namespace App\Http\Controllers\Seller;

use App\Enums\InventoryMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\AdjustStockRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProductStockController extends Controller
{
    public function store(
        AdjustStockRequest $request,
        Product $product,
        ProductVariant $variant,
        InventoryService $inventory,
    ): RedirectResponse {
        abort_unless($variant->product_id === $product->id, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $type = InventoryMovementType::from((string) $request->validated('type'));
        $quantity = (int) $request->validated('quantity');

        $inventory->adjust(
            $variant,
            $type === InventoryMovementType::Restock ? abs($quantity) : $quantity,
            $type,
            $user,
            $request->validated('note'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Stok diperbarui.'),
        ]);

        return back();
    }
}
