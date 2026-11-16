<?php

namespace App\Http\Requests\Seller;

use App\Enums\InventoryMovementType;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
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
            'type' => [
                'required',
                Rule::in([
                    InventoryMovementType::Restock->value,
                    InventoryMovementType::Adjustment->value,
                ]),
            ],
            'quantity' => ['required', 'integer', 'between:-1000000,1000000', 'not_in:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('type') === InventoryMovementType::Restock->value && (int) $this->input('quantity') < 1) {
                $validator->errors()->add('quantity', 'Jumlah stok masuk harus lebih dari nol.');
            }
        });
    }
}
