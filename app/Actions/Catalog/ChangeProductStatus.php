<?php

namespace App\Actions\Catalog;

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeProductStatus
{
    private const ADMIN_ONLY = [ProductStatus::Active, ProductStatus::Rejected, ProductStatus::Blocked];

    public function execute(Product $product, ProductStatus $target, User $actor, ?string $reason = null): Product
    {
        if (in_array($target, self::ADMIN_ONLY, true) && ! $actor->isAdmin()) {
            throw new AuthorizationException('Hanya admin yang dapat melakukan perubahan status ini.');
        }

        $reason = filled($reason) ? trim((string) $reason) : null;

        if ($target->requiresReason() && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi.']);
        }

        return DB::transaction(function () use ($product, $target, $reason): Product {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            if (! $locked->status->canTransitionTo($target)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status produk tidak diizinkan.']);
            }

            if ($target === ProductStatus::PendingReview && ! $locked->variants()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Aktifkan minimal satu varian sebelum mengajukan tinjauan.',
                ]);
            }

            $locked->status = $target;
            $locked->status_reason = $reason;

            if ($target === ProductStatus::Active && $locked->published_at === null) {
                $locked->published_at = now();
            }

            $locked->save();

            return $locked;
        });
    }
}
