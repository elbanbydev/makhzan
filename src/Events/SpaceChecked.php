<?php

declare(strict_types=1);

namespace Makhzan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Makhzan\Models\MakhzanSpace;

/** Fired after every live health check, passing or failing. */
class SpaceChecked
{
    use Dispatchable;

    public function __construct(
        public readonly MakhzanSpace $space,
        public readonly bool $ok,
        public readonly string $message,
    ) {}
}
