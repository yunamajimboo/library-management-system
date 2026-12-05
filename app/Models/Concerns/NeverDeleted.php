<?php

namespace App\Models\Concerns;

use RuntimeException;

/**
 * Historical records (circulation, payments, audit) must never be removed.
 * Use cancellation, reversal or deactivation instead.
 */
trait NeverDeleted
{
    public static function bootNeverDeleted(): void
    {
        static::deleting(function () {
            throw new RuntimeException('Historical records cannot be deleted. Cancel, reverse or deactivate instead.');
        });
    }
}
