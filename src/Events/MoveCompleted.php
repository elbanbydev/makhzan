<?php

declare(strict_types=1);

namespace Makhzan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Makhzan\Models\MakhzanMove;

/** Fired when a background drain between two spaces finishes (with or without failures). */
class MoveCompleted
{
    use Dispatchable;

    public function __construct(public readonly MakhzanMove $move) {}
}
