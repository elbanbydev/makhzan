<?php

declare(strict_types=1);

namespace Storely\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Storely\Models\StorelySpace;

/** Fired after every live health check, passing or failing. */
class SpaceChecked
{
    use Dispatchable;

    public function __construct(
        public readonly StorelySpace $space,
        public readonly bool $ok,
        public readonly string $message,
    ) {}
}
