<?php

declare(strict_types=1);

namespace Storely\Exceptions;

/** No space can currently accept the file (none active, healthy, or with capacity). */
class NoUsableSpaceException extends StorelyException {}
