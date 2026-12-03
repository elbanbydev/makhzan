<?php

declare(strict_types=1);

namespace Makhzan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Makhzan\Models\MakhzanSpace;

/**
 * Fired once when a space's used bytes cross the configured warning percent of its
 * declared capacity (crossing only, not on every write above the line).
 */
class SpaceCapacityWarning
{
    use Dispatchable;

    public function __construct(
        public readonly MakhzanSpace $space,
        public readonly int $usedBytes,
        public readonly int $capacityBytes,
        public readonly int $percent,
    ) {}
}
