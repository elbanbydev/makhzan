<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\DriverFactory;
use Makhzan\Exceptions\MakhzanException;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanSpace;

class VerifyCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:verify {--space= : Verify copies on one space by id or name}';

    /** @var string */
    protected $description = 'Check that every recorded file copy still exists on its space.';

    public function handle(DriverFactory $drivers): int
    {
        $query = MakhzanFileLocation::query()->with(['space'])->orderBy('id');
        $selector = $this->option('space');
        if (is_string($selector) && $selector !== '') {
            $space = is_numeric($selector)
                ? MakhzanSpace::find((int) $selector)
                : MakhzanSpace::where('name', $selector)->first();
            if ($space === null) {
                $this->error('Space not found: '.$selector);

                return self::FAILURE;
            }
            $query->where('makhzan_space_id', $space->id);
        }

        $checked = 0;
        $missing = 0;
        $unreachable = 0;
        foreach ($query->cursor() as $location) {
            /** @var MakhzanFileLocation $location */
            $space = $location->space;
            if ($space === null) {
                continue;
            }
            $checked++;
            try {
                if ($drivers->make($space)->exists($location->locator)) {
                    $location->forceFill(['verified_at' => now()])->save();
                } else {
                    $missing++;
                    $this->warn("missing: file {$location->makhzan_file_id} on space {$space->name} ({$space->id})");
                }
            } catch (MakhzanException $e) {
                $unreachable++;
                $this->warn("unreachable: space {$space->name} ({$space->id}): {$e->getMessage()}");
            }
        }

        $this->info("verified {$checked} copies: {$missing} missing, {$unreachable} unreachable.");

        return $missing === 0 && $unreachable === 0 ? self::SUCCESS : self::FAILURE;
    }
}
