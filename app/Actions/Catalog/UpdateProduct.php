<?php

namespace App\Actions\Catalog;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateProduct
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $variants
     */
    public function execute(Product $product, array $data, array $variants): Product
    {
        $this->assertCategoryIsUsable((int) $data['category_id']);

        return DB::transaction(function () use ($product, $data, $variants): Product {
            $product->fill([
                'category_id' => (int) $data['category_id'],
                'name' => (string) $data['name'],
                'description' => filled($data['description'] ?? null) ? (string) $data['description'] : null,
            ]);

            if ($product->isDirty(['category_id', 'name', 'description']) && $product->status === ProductStatus::Active) {
                $product->status = ProductStatus::PendingReview;
            }

            $product->save();

            foreach (array_values($variants) as $index => $row) {
                $variant = ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->find((int) $row['id']);

                if ($variant === null) {
                    throw ValidationException::withMessages(["variants.{$index}.id" => 'Varian tidak ditemukan.']);
                }

                $variant->fill([
                    'name' => (string) $row['name'],
                    'price' => (int) $row['price'],
                    'compare_at_price' => filled($row['compare_at_price'] ?? null) ? (int) $row['compare_at_price'] : null,
                    'weight_grams' => (int) $row['weight_grams'],
                    'is_active' => (bool) ($row['is_active'] ?? false),
                ])->save();
            }

            if (
                in_array($product->status, [ProductStatus::Active, ProductStatus::PendingReview], true)
                && ! $product->variants()->where('is_active', true)->exists()
            ) {
                throw ValidationException::withMessages([
                    'variants' => 'Produk yang aktif atau sedang ditinjau harus memiliki minimal satu varian aktif.',
                ]);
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
}
