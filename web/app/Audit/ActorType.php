<?php

declare(strict_types=1);

namespace App\Audit;

/** Who performed an audited action (rulebook 03). */
enum ActorType: string
{
    case User = 'user';
    case PlatformStaff = 'platform_staff';
    case System = 'system';
}
