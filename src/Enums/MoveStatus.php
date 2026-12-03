<?php

declare(strict_types=1);

namespace Makhzan\Enums;

enum MoveStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
