<?php

declare(strict_types=1);

namespace Makhzan\Exceptions;

/**
 * Every candidate space rejected the write. Carries the per-space failures.
 */
class AllSpacesFailedException extends MakhzanException
{
    /** @param  array<int, string>  $failures  space id => failure message */
    public function __construct(public readonly array $failures)
    {
        parent::__construct('All candidate storage spaces failed to store the file.');
    }
}
