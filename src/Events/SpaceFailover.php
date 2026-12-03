<?php

declare(strict_types=1);

namespace Makhzan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Makhzan\Models\MakhzanSpace;

/** Fired when a write fails on one space and Makhzan moves on to the next candidate. */
class SpaceFailover
{
    use Dispatchable;

    public function __construct(
        public readonly MakhzanSpace $from,
        public readonly MakhzanSpace $to,
        public readonly string $reason,
    ) {}
}
