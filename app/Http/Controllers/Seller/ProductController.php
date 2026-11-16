<?php

namespace App\Http\Controllers\Seller;

use App\Actions\Catalog\ChangeProductStatus;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\UpdateProduct;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\ChangeProductStatusRequest;
use App\Http\Requests\Seller\StoreProductRequest;
use App\Http\Requests\Seller\UpdateProductRequest;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\User;
use App\Services\Catalog\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Product::class);

        $shop = $this->shop($this->user($request));
        $statusFilter = ProductStatus::tryFrom((string) $request->query('status', ''));

        $stockQuery = fn (string $select): Builder => Inventory::query()
            ->selectRaw($select)
            ->join('product_variants', 'product_variants.id', '=', 'inventory.product_variant_id')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->whereNull('product_variants.deleted_at');

        $paginator = Product::query()
            ->select('products.*')
            ->addSelect([
                'stock_total' => $stockQuery(
                    'COALESCE(SUM(CAST(on_hand_quantity AS SIGNED) - CAST(reserved_quantity AS SIGNED)), 0)',
                ),
                'low_stock_variants' => $stockQuery('COUNT(*)')
                    ->whereRaw('CAST(on_hand_quantity AS SIGNED) - CAST(reserved_quantity AS SIGNED) <= low_stock_threshold'),
            ])
            ->with('category:id,name')
            ->withCount('variants')
            ->where('shop_id', $shop->id)
            ->when($statusFilter, fn ($query, ProductStatus $status) => $query->where('status', $status->value))
            ->latest('products.updated_at')
            ->simplePaginate(15)
            ->withQueryString();

        return Inertia::render('Seller/Products/Index', [
            'products' => [
                'data' => $paginator->getCollection()->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'status' => $product->status->value,
                    'category' => $product->category->name,
                    'variants_count' => (int) $product->getAttribute('variants_count'),
                    'min_price' => $product->min_price,
                    'stock_total' => (int) $product->getAttribute('stock_total'),
                    'low_stock' => (int) $product->getAttribute('low_stock_variants') > 0,
                    'updated_at' => $product->updated_at?->toDateString(),
                ])->values()->all(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'status' => $statusFilter?->value,
            'statuses' => array_map(fn (ProductStatus $case): string => $case->value, ProductStatus::cases()),
        ]);
    }

    public function create(CategoryTree $tree): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('Seller/Products/Create', [
            'categories' => $tree->selectOptions(),
        ]);
    }

    public function store(StoreProductRequest $request, CreateProduct $action): RedirectResponse
    {
        $user = $this->user($request);

        $product = $action->execute(
            $this->shop($user),
            $request->safe()->only(['category_id', 'name', 'description']),
            $request->variantData(),
            $user,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Produk dibuat sebagai draf. Lengkapi lalu ajukan tinjauan.'),
        ]);

        return to_route('seller.products.edit', $product);
    }

    public function edit(Product $product, CategoryTree $tree): Response
    {
        Gate::authorize('update', $product);

        return Inertia::render('Seller/Products/Edit', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'category_id' => $product->category_id,
                'status' => $product->status->value,
                'status_reason' => $product->status_reason,
            ],
            'variants' => $product->variants()->with('inventory')->get()->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'name' => $variant->name,
                'options' => $variant->options ?? [],
                'price' => $variant->price,
                'compare_at_price' => $variant->compare_at_price,
                'weight_grams' => $variant->weight_grams,
                'is_active' => $variant->is_active,
                'on_hand' => $variant->inventory?->on_hand_quantity ?? 0,
                'reserved' => $variant->inventory?->reserved_quantity ?? 0,
                'available' => $variant->inventory?->availableQuantity() ?? 0,
            ])->values()->all(),
            'categories' => $tree->selectOptions(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProduct $action): RedirectResponse
    {
        $wasActive = $product->status === ProductStatus::Active;

        $action->execute(
            $product,
            $request->safe()->only(['category_id', 'name', 'description']),
            $request->variantRows(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $wasActive && $product->status === ProductStatus::PendingReview
                ? __('Produk diperbarui dan diajukan ulang untuk ditinjau admin.')
                : __('Produk diperbarui.'),
        ]);

        return to_route('seller.products.edit', $product);
    }

    public function status(ChangeProductStatusRequest $request, Product $product, ChangeProductStatus $action): RedirectResponse
    {
        $action->execute(
            $product,
            ProductStatus::from((string) $request->validated('status')),
            $this->user($request),
            $request->validated('reason'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Status produk diperbarui.'),
        ]);

        return back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function shop(User $user): Shop
    {
        return $user->shop ?? abort(403);
    }
}
