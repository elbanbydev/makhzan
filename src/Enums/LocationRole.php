<?php

declare(strict_types=1);

namespace Storely\Enums;

enum LocationRole: string
{
    case Primary = 'primary';
    case Mirror = 'mirror';
}
