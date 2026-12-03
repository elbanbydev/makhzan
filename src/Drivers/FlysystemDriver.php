<?php

declare(strict_types=1);

namespace Makhzan\Drivers;

use DateTimeInterface;
use Illuminate\Contracts\Filesystem\Filesystem;
use Makhzan\Contracts\StorageDriver;
use Makhzan\Contracts\SupportsTemporaryUrls;
use Makhzan\Exceptions\MakhzanException;
use Throwable;

/** Shared by local-disk spaces and the S3-compatible providers (R2, B2, S3). Locator = object key. */
class FlysystemDriver implements StorageDriver, SupportsTemporaryUrls
{
    public function __construct(private readonly Filesystem $disk) {}

    public function put(string $key, $stream, ?string $mime = null): string
    {
        try {
            $ok = $this->disk->writeStream($key, $stream, $mime ? ['mimetype' => $mime] : []);
        } catch (Throwable $e) {
            throw new MakhzanException('Uploading the file to the space failed.', 0, $e);
        }
        if ($ok === false) {
            throw new MakhzanException('Uploading the file to the space failed.');
        }

        return $key;
    }

    public function read(string $locator)
    {
        try {
            $stream = $this->disk->readStream($locator);
        } catch (Throwable $e) {
            throw new MakhzanException('Reading the file from the space failed.', 0, $e);
        }
        if (! is_resource($stream)) {
            throw new MakhzanException('The file does not exist on the space.');
        }

        return $stream;
    }

    public function delete(string $locator): void
    {
        try {
            $this->disk->delete($locator);
        } catch (Throwable $e) {
            throw new MakhzanException('Deleting the file from the space failed.', 0, $e);
        }
    }

    public function exists(string $locator): bool
    {
        try {
            return $this->disk->exists($locator);
        } catch (Throwable $e) {
            throw new MakhzanException('Reaching the space failed.', 0, $e);
        }
    }

    public function temporaryUrl(string $locator, DateTimeInterface $expiresAt): string
    {
        try {
            return $this->disk->temporaryUrl($locator, $expiresAt);
        } catch (Throwable $e) {
            throw new MakhzanException('This space cannot create temporary URLs.', 0, $e);
        }
    }

    public function test(): string
    {
        $key = '.makhzan-check/'.bin2hex(random_bytes(8)).'.txt';
        $payload = 'makhzan-'.bin2hex(random_bytes(8));
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new MakhzanException('Could not open a temporary stream.');
        }
        fwrite($stream, $payload);
        rewind($stream);

        $locator = $this->put($key, $stream, 'text/plain');
        try {
            $back = stream_get_contents($this->read($locator));
            if ($back !== $payload) {
                throw new MakhzanException('The read-back content does not match the uploaded content.');
            }
        } finally {
            $this->delete($locator);
        }

        return 'Check passed: write, read back and delete.';
    }
}
