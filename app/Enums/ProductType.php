<?php

namespace App\Enums;

enum ProductType: string
{
    case LimitedEdition = 'limited_edition';
    case Simple = 'simple';
    case Bundle = 'bundle';
}
