<?php

declare(strict_types=1);

namespace Storely\Services;

use Illuminate\Support\Collection;
use Storely\Models\StorelySpace;

/** Live health checks, one space or all of them. Wire checkAll() into the scheduler. */
class HealthService
{
    public function __construct(private readonly SpaceService $spaces) {}

    public function check(StorelySpace $space): StorelySpace
    {
        return $this->spaces->check($space);
    }

    /**
     * Checks every non-deleted space. Returns the spaces keyed by id with the outcome.
     *
     * @return Collection<int, StorelySpace>
     */
    public function checkAll(): Collection
    {
        return StorelySpace::query()->orderBy('priority')->orderBy('id')->get()
            ->map(fn (StorelySpace $space) => $this->spaces->check($space))
            ->keyBy('id');
    }

    /**
     * Spaces that currently serve files but whose last check failed.
     *
     * @return Collection<int, StorelySpace>
     */
    public function unhealthy(): Collection
    {
        return StorelySpace::query()->get()
            ->filter(fn (StorelySpace $space) => $space->status->needsPassingCheck() && ! $space->hasPassingCheck())
            ->values();
    }
}
