<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\HealthService;

class HealthCheckCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:health {--space= : Check one space by id or name}';

    /** @var string */
    protected $description = 'Run the live health check on every storage space (or one).';

    public function handle(HealthService $health): int
    {
        $selector = $this->option('space');
        if (is_string($selector) && $selector !== '') {
            $space = is_numeric($selector)
                ? MakhzanSpace::find((int) $selector)
                : MakhzanSpace::where('name', $selector)->first();
            if ($space === null) {
                $this->error('Space not found: '.$selector);

                return self::FAILURE;
            }
            $result = $health->check($space);
            $this->line(($result->last_check_ok ? 'OK   ' : 'FAIL ').$result->name.': '.($result->last_check_message ?? ''));

            return $result->last_check_ok ? self::SUCCESS : self::FAILURE;
        }

        $failed = 0;
        foreach ($health->checkAll() as $space) {
            $this->line(($space->last_check_ok ? 'OK   ' : 'FAIL ').$space->name.': '.($space->last_check_message ?? ''));
            $space->last_check_ok || $failed++;
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
