<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly int $variantId)
    {
        parent::__construct("Stok tidak mencukupi untuk varian {$variantId}.");
    }
}
