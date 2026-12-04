<?php

declare(strict_types=1);

namespace Storely\Contracts;

interface StorageDriver
{
    /**
     * Stores the contents and returns the locator to keep with the file location.
     *
     * @param  resource  $stream
     */
    public function put(string $key, $stream, ?string $mime = null): string;

    /**
     * Opens the stored object for reading.
     *
     * @return resource
     */
    public function read(string $locator);

    public function delete(string $locator): void;

    public function exists(string $locator): bool;

    /** Live round trip (write, read back, delete). Returns a short human message or throws StorelyException. */
    public function test(): string;
}
