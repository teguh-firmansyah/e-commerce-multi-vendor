<?php

namespace App\Http\Requests\Seller;

use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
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
            'variants.*.sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'variants.*.name' => ['required', 'string', 'max:150'],
            'variants.*.options' => ['nullable', 'array', 'max:3'],
            'variants.*.options.*.name' => ['nullable', 'string', 'max:50'],
            'variants.*.options.*.value' => ['nullable', 'string', 'max:50'],
            'variants.*.price' => ['required', 'integer', 'min:100', 'max:1000000000'],
            'variants.*.compare_at_price' => ['nullable', 'integer', 'max:1000000000'],
            'variants.*.weight_grams' => ['required', 'integer', 'min:1', 'max:100000'],
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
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

                foreach ((array) ($variant['options'] ?? []) as $optionIndex => $option) {
                    $option = is_array($option) ? $option : [];
                    $hasName = filled($option['name'] ?? null);
                    $hasValue = filled($option['value'] ?? null);

                    if ($hasName && ! $hasValue) {
                        $validator->errors()->add("variants.{$index}.options.{$optionIndex}.value", 'Nilai opsi wajib diisi.');
                    }

                    if ($hasValue && ! $hasName) {
                        $validator->errors()->add("variants.{$index}.options.{$optionIndex}.name", 'Nama opsi wajib diisi.');
                    }
                }
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function variantData(): array
    {
        $variants = $this->validated('variants');
        $result = [];

        foreach (is_array($variants) ? array_values($variants) : [] as $variant) {
            $options = [];

            foreach ((array) ($variant['options'] ?? []) as $row) {
                if (filled($row['name'] ?? null) && filled($row['value'] ?? null)) {
                    $options[trim((string) $row['name'])] = trim((string) $row['value']);
                }
            }

            $result[] = [...$variant, 'options' => $options];
        }

        return $result;
    }
}
