<?php

namespace App\Enums;

/** Who may see a product's price. A viewer who cannot see it cannot buy it. */
enum PriceVisibility: string
{
    case Public = 'public';
    case Members = 'members';
    case FoundingCircle = 'founding_circle';
    case Hidden = 'hidden';
}
