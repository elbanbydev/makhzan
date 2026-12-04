<?php

declare(strict_types=1);

namespace Storely\Enums;

enum SpaceStatus: string
{
    case Active = 'active';
    case ReadOnly = 'read_only';
    case Draining = 'draining';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::ReadOnly => 'Read only',
            self::Draining => 'Draining',
            self::Disabled => 'Disabled',
        };
    }

    /** Statuses that serve files and so need a passing live check. */
    public function needsPassingCheck(): bool
    {
        return $this !== self::Disabled;
    }

    public function acceptsWrites(): bool
    {
        return $this === self::Active;
    }
}
