<?php

declare(strict_types=1);

namespace Storely\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Storely\Models\StorelySpace;

/** Fired when a write fails on one space and Storely moves on to the next candidate. */
class SpaceFailover
{
    use Dispatchable;

    public function __construct(
        public readonly StorelySpace $from,
        public readonly StorelySpace $to,
        public readonly string $reason,
    ) {}
}
