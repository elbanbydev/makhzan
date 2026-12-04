<?php

declare(strict_types=1);

namespace Storely\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Storely\Models\StorelySpace;

/**
 * Fired once when a space's used bytes cross the configured warning percent of its
 * declared capacity (crossing only, not on every write above the line).
 */
class SpaceCapacityWarning
{
    use Dispatchable;

    public function __construct(
        public readonly StorelySpace $space,
        public readonly int $usedBytes,
        public readonly int $capacityBytes,
        public readonly int $percent,
    ) {}
}
