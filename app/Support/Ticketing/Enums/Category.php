<?php

namespace App\Support\Ticketing\Enums;

enum Category: string
{
    case ACCOUNT = 'ACCOUNT';
    case TECHNICAL = 'TECHNICAL';
    case BUG = 'BUG';
    case BUSINESS = 'BUSINESS';
}
