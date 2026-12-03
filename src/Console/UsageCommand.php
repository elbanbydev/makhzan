<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\SpaceService;

class UsageCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:usage';

    /** @var string */
    protected $description = 'Show usage per storage space (files, bytes, percent of capacity).';

    public function handle(SpaceService $spaces): int
    {
        $rows = [];
        foreach (MakhzanSpace::query()->orderBy('priority')->orderBy('id')->get() as $space) {
            $u = $spaces->usage($space);
            $rows[] = [
                $space->id,
                $space->name,
                $space->driver->label(),
                $space->status->label(),
                $space->priority,
                $u['files'],
                $this->human($u['bytes']),
                $u['percent'] === null ? 'unknown' : $u['percent'].'%'.($u['warning'] ? ' !' : ''),
            ];
        }

        $this->table(['ID', 'Space', 'Driver', 'Status', 'Priority', 'Files', 'Used', 'Capacity'], $rows);

        return self::SUCCESS;
    }

    private function human(int $bytes): string
    {
        foreach (['GB' => 1 << 30, 'MB' => 1 << 20, 'KB' => 1 << 10] as $unit => $div) {
            if ($bytes >= $div) {
                return number_format($bytes / $div, 1).' '.$unit;
            }
        }

        return $bytes.' B';
    }
}
