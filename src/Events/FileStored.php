<?php

declare(strict_types=1);

namespace Storely\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Storely\Models\StorelyFile;
use Storely\Models\StorelyFileLocation;

class FileStored
{
    use Dispatchable;

    public function __construct(
        public readonly StorelyFile $file,
        public readonly StorelyFileLocation $location,
        public readonly bool $deduplicated,
    ) {}
}
