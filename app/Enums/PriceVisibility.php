<?php

namespace App\Enums;

/**
 * Who may see a product's price. A viewer who cannot see it cannot buy it.
 * `Hidden` reads "price on request"; `NoPrice` shows nothing in its place.
 */
enum PriceVisibility: string
{
    case Public = 'public';
    case Members = 'members';
    case FoundingCircle = 'founding_circle';
    case Hidden = 'hidden';
    case NoPrice = 'no_price';
}
