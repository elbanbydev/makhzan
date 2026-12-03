<?php

declare(strict_types=1);

namespace Makhzan;

use Makhzan\Enums\SpaceDriver;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanMove;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\DrainService;
use Makhzan\Services\FileStoreService;
use Makhzan\Services\GcService;
use Makhzan\Services\HealthService;
use Makhzan\Services\RuleService;
use Makhzan\Services\SpaceService;

/**
 * Makhzan entry point. Wraps the services behind one manager for the facade and DI.
 */
class Makhzan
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
    public function store($stream, string $name, ?string $mime = null, string $category = 'general'): MakhzanFile
    {
        return $this->files->store($stream, $name, $mime, $category);
    }

    public function gc(): GcService
    {
        return $this->gc;
    }

    /** A short-lived URL to one live copy, or null when no space can sign one. */
    public function temporaryUrl(MakhzanFile $file, int $minutes = 5): ?string
    {
        return $this->files->temporaryUrl($file, $minutes);
    }

    /** Undoes a soft delete; throws when no copy is left to restore. */
    public function restore(MakhzanFile $file): MakhzanFile
    {
        return $this->files->restore($file);
    }

    /** Soft-deletes the file; remote copies stay until forceDelete() or makhzan:prune. */
    public function delete(MakhzanFile $file): void
    {
        $this->files->delete($file);
    }

    /** Permanently removes the file and every remote copy. */
    public function forceDelete(MakhzanFile $file): void
    {
        $this->files->forceDelete($file);
    }

    /**
     * Opens the file for reading, failing over across its copies.
     *
     * @return array{stream: resource, space: MakhzanSpace}
     */
    public function read(MakhzanFile $file): array
    {
        return $this->files->read($file);
    }

    /** @param  array<string, string|null>  $credentials */
    public function addSpace(string $name, SpaceDriver $driver, array $credentials, int $priority = 100, ?int $capacityBytes = null): MakhzanSpace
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

    public function drain(MakhzanSpace $from, MakhzanSpace $to, ?int $startedBy = null): MakhzanMove
    {
        return $this->drain->start($from, $to, $startedBy);
    }
}
