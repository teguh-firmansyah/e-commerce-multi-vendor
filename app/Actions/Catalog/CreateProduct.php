<?php

namespace App\Actions\Catalog;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateProduct
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $variants
     */
    public function execute(Shop $shop, array $data, array $variants, ?User $actor = null): Product
    {
        if (! $shop->isApproved()) {
            throw new AuthorizationException('Toko belum disetujui.');
        }

        $this->assertCategoryIsUsable((int) $data['category_id']);

        $prepared = $this->prepareVariants($variants);

        return DB::transaction(function () use ($shop, $data, $prepared, $actor): Product {
            $product = new Product([
                'category_id' => (int) $data['category_id'],
                'name' => (string) $data['name'],
                'description' => filled($data['description'] ?? null) ? (string) $data['description'] : null,
            ]);
            $product->shop_id = $shop->id;
            $product->slug = $this->uniqueSlug((string) $data['name']);
            $product->status = ProductStatus::Draft;
            $product->save();

            foreach ($prepared as $index => $item) {
                $variant = new ProductVariant([
                    'sku' => $item['sku'],
                    'name' => $item['name'],
                    'options' => $item['options'],
                    'price' => $item['price'],
                    'compare_at_price' => $item['compare_at_price'],
                    'weight_grams' => $item['weight_grams'],
                    'is_active' => $item['is_active'],
                    'sort_order' => $index,
                ]);
                $variant->product_id = $product->id;
                $variant->options_hash = $item['hash'];
                $variant->save();

                $this->inventory->initialize($variant, $item['stock'], $actor);
            }

            $product->refreshMinPrice();

            return $product;
        });
    }

    private function assertCategoryIsUsable(int $categoryId): void
    {
        $category = Category::query()->find($categoryId);

        if ($category === null) {
            throw ValidationException::withMessages(['category_id' => 'Kategori tidak ditemukan.']);
        }

        for ($node = $category; $node !== null; $node = $node->parent) {
            if (! $node->is_active) {
                throw ValidationException::withMessages(['category_id' => 'Kategori tidak aktif.']);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     * @return array<int, array{sku: string, name: string, options: array<string, string>, hash: string, price: int, compare_at_price: int|null, weight_grams: int, stock: int, is_active: bool}>
     */
    private function prepareVariants(array $variants): array
    {
        if ($variants === []) {
            throw ValidationException::withMessages(['variants' => 'Produk harus memiliki minimal satu varian.']);
        }

        $errors = [];
        $seenSkus = [];
        $seenHashes = [];
        $prepared = [];

        foreach (array_values($variants) as $index => $variant) {
            $options = $this->normalizeOptions($variant['options'] ?? []);
            $hash = ProductVariant::hashAttributes($options);
            $sku = strtoupper(trim((string) $variant['sku']));

            if (isset($seenSkus[$sku])) {
                $errors["variants.{$index}.sku"] = 'SKU ganda dalam produk ini.';
            }

            if (isset($seenHashes[$hash])) {
                $errors["variants.{$index}.options"] = 'Kombinasi varian ganda.';
            }

            $seenSkus[$sku] = true;
            $seenHashes[$hash] = true;

            $prepared[$index] = [
                'sku' => $sku,
                'name' => (string) $variant['name'],
                'options' => $options,
                'hash' => $hash,
                'price' => (int) $variant['price'],
                'compare_at_price' => filled($variant['compare_at_price'] ?? null) ? (int) $variant['compare_at_price'] : null,
                'weight_grams' => (int) $variant['weight_grams'],
                'stock' => (int) ($variant['stock'] ?? 0),
                'is_active' => (bool) ($variant['is_active'] ?? true),
            ];
        }

        $existing = ProductVariant::withTrashed()
            ->whereIn('sku', array_keys($seenSkus))
            ->pluck('sku')
            ->map(fn (mixed $sku): string => strtoupper((string) $sku))
            ->all();

        foreach ($prepared as $index => $item) {
            if (in_array($item['sku'], $existing, true) && ! isset($errors["variants.{$index}.sku"])) {
                $errors["variants.{$index}.sku"] = 'SKU sudah dipakai.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $prepared;
    }

    /**
     * @return array<string, string>
     */
    private function normalizeOptions(mixed $options): array
    {
        if (! is_array($options)) {
            return [];
        }

        $normalized = [];

        foreach ($options as $key => $value) {
            $name = trim((string) $key);
            $label = trim((string) $value);

            if ($name !== '' && $label !== '') {
                $normalized[$name] = $label;
            }
        }

        return $normalized;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'produk';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (Product::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }
}
