<?php

declare(strict_types=1);

namespace Makhzan\Contracts;

use DateTimeInterface;

/** Drivers that can hand out a short-lived URL to a stored object (S3-family presigned URLs). */
interface SupportsTemporaryUrls
{
    /**
     * A URL valid until $expiresAt. Throws MakhzanException when the space
     * cannot produce one (unsupported disk, unreachable provider).
     */
    public function temporaryUrl(string $locator, DateTimeInterface $expiresAt): string;
}
