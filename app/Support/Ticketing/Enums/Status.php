<?php

namespace App\Support\Ticketing\Enums;

enum Status: string
{
    case PENDING = 'PENDING';
    // IN_PROGRESS is reserved — not currently assigned by any handler.
    case IN_PROGRESS = 'IN_PROGRESS';
    case RESOLVED = 'RESOLVED';
    case ESCALATED = 'ESCALATED';
}
