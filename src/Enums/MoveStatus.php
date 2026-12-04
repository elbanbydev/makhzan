<?php

declare(strict_types=1);

namespace Storely\Enums;

enum MoveStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
