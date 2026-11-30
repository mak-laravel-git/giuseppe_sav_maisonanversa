<?php

namespace App\Enums;

/**
 * What fills the background of the homepage hero.
 */
enum HomeHeroMediaType: string
{
    case Image = 'image';
    case Video = 'video';
}
