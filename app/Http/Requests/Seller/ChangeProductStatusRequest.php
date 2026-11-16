<?php

namespace App\Http\Requests\Seller;

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeProductStatusRequest extends FormRequest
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
            'status' => [
                'required',
                Rule::in([
                    ProductStatus::PendingReview->value,
                    ProductStatus::Archived->value,
                    ProductStatus::Draft->value,
                ]),
            ],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
