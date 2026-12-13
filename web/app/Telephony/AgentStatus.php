<?php

declare(strict_types=1);

namespace App\Telephony;

/** What an agent told the platform about their availability (ADR-0042). */
enum AgentStatus: string
{
    case Offline = 'offline';
    case Available = 'available';
    case Break = 'break';
}
