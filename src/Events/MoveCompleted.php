<?php

declare(strict_types=1);

namespace Storely\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Storely\Models\StorelyMove;

/** Fired when a background drain between two spaces finishes (with or without failures). */
class MoveCompleted
{
    use Dispatchable;

    public function __construct(public readonly StorelyMove $move) {}
}
