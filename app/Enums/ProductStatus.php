<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Active = 'active';
    case Rejected = 'rejected';
    case Blocked = 'blocked';
    case Archived = 'archived';

    public function isPurchasable(): bool
    {
        return $this === self::Active;
    }

    public function requiresReason(): bool
    {
        return in_array($this, [self::Rejected, self::Blocked], true);
    }

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::PendingReview, self::Archived],
            self::PendingReview => [self::Active, self::Rejected, self::Draft],
            self::Active => [self::Archived, self::Blocked],
            self::Rejected => [self::Draft, self::PendingReview],
            self::Blocked => [self::Active],
            self::Archived => [self::Draft],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
