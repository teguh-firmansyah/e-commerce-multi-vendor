<?php

namespace App\Http\Requests\Seller;

use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product && ($this->user()?->can('update', $product) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.id' => ['required', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:150'],
            'variants.*.price' => ['required', 'integer', 'min:100', 'max:1000000000'],
            'variants.*.compare_at_price' => ['nullable', 'integer', 'max:1000000000'],
            'variants.*.weight_grams' => ['required', 'integer', 'min:1', 'max:100000'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ((array) $this->input('variants', []) as $index => $variant) {
                $variant = is_array($variant) ? $variant : [];
                $compare = $variant['compare_at_price'] ?? null;

                if (filled($compare) && (int) $compare <= (int) ($variant['price'] ?? 0)) {
                    $validator->errors()->add(
                        "variants.{$index}.compare_at_price",
                        'Harga sebelum diskon harus lebih besar dari harga jual.',
                    );
                }
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function variantRows(): array
    {
        $variants = $this->validated('variants');

        return is_array($variants) ? array_values($variants) : [];
    }
}
