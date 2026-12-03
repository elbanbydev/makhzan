<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Illuminate\Support\Collection;
use Makhzan\Models\MakhzanSpace;

/** Live health checks, one space or all of them. Wire checkAll() into the scheduler. */
class HealthService
{
    public function __construct(private readonly SpaceService $spaces) {}

    public function check(MakhzanSpace $space): MakhzanSpace
    {
        return $this->spaces->check($space);
    }

    /**
     * Checks every non-deleted space. Returns the spaces keyed by id with the outcome.
     *
     * @return Collection<int, MakhzanSpace>
     */
    public function checkAll(): Collection
    {
        return MakhzanSpace::query()->orderBy('priority')->orderBy('id')->get()
            ->map(fn (MakhzanSpace $space) => $this->spaces->check($space))
            ->keyBy('id');
    }

    /**
     * Spaces that currently serve files but whose last check failed.
     *
     * @return Collection<int, MakhzanSpace>
     */
    public function unhealthy(): Collection
    {
        return MakhzanSpace::query()->get()
            ->filter(fn (MakhzanSpace $space) => $space->status->needsPassingCheck() && ! $space->hasPassingCheck())
            ->values();
    }
}
