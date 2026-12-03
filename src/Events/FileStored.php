<?php

declare(strict_types=1);

namespace Makhzan\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;

class FileStored
{
    use Dispatchable;

    public function __construct(
        public readonly MakhzanFile $file,
        public readonly MakhzanFileLocation $location,
        public readonly bool $deduplicated,
    ) {}
}
