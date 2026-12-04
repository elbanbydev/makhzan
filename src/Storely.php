<?php

declare(strict_types=1);

namespace Storely;

use Storely\Enums\SpaceDriver;
use Storely\Models\StorelyFile;
use Storely\Models\StorelyMove;
use Storely\Models\StorelySpace;
use Storely\Services\DrainService;
use Storely\Services\FileStoreService;
use Storely\Services\GcService;
use Storely\Services\HealthService;
use Storely\Services\RuleService;
use Storely\Services\SpaceService;

/**
 * Storely entry point. Wraps the services behind one manager for the facade and DI.
 */
class Storely
{
    public function __construct(
        private readonly SpaceService $spaces,
        private readonly FileStoreService $files,
        private readonly HealthService $health,
        private readonly DrainService $drain,
        private readonly RuleService $rules,
        private readonly GcService $gc,
    ) {}

    public function spaces(): SpaceService
    {
        return $this->spaces;
    }

    public function files(): FileStoreService
    {
        return $this->files;
    }

    public function health(): HealthService
    {
        return $this->health;
    }

    public function drains(): DrainService
    {
        return $this->drain;
    }

    public function rules(): RuleService
    {
        return $this->rules;
    }

    /**
     * Stores the stream on the first writable space in fill order, with failover.
     *
     * @param  resource  $stream
     */
    public function store($stream, string $name, ?string $mime = null, string $category = 'general'): StorelyFile
    {
        return $this->files->store($stream, $name, $mime, $category);
    }

    public function gc(): GcService
    {
        return $this->gc;
    }

    /** A short-lived URL to one live copy, or null when no space can sign one. */
    public function temporaryUrl(StorelyFile $file, int $minutes = 5): ?string
    {
        return $this->files->temporaryUrl($file, $minutes);
    }

    /** Undoes a soft delete; throws when no copy is left to restore. */
    public function restore(StorelyFile $file): StorelyFile
    {
        return $this->files->restore($file);
    }

    /** Soft-deletes the file; remote copies stay until forceDelete() or storely:prune. */
    public function delete(StorelyFile $file): void
    {
        $this->files->delete($file);
    }

    /** Permanently removes the file and every remote copy. */
    public function forceDelete(StorelyFile $file): void
    {
        $this->files->forceDelete($file);
    }

    /**
     * Opens the file for reading, failing over across its copies.
     *
     * @return array{stream: resource, space: StorelySpace}
     */
    public function read(StorelyFile $file): array
    {
        return $this->files->read($file);
    }

    /** @param  array<string, string|null>  $credentials */
    public function addSpace(string $name, SpaceDriver $driver, array $credentials, int $priority = 100, ?int $capacityBytes = null): StorelySpace
    {
        return $this->spaces->create($name, $driver, $credentials, $priority, $capacityBytes);
    }

    /**
     * Usage per space, keyed by space id.
     *
     * @return array<int, array{files: int, bytes: int, percent: int|null, warning: bool}>
     */
    public function usage(): array
    {
        return $this->spaces->usageAll();
    }

    public function drain(StorelySpace $from, StorelySpace $to, ?int $startedBy = null): StorelyMove
    {
        return $this->drain->start($from, $to, $startedBy);
    }
}
