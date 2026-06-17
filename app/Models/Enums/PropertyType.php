<?php

namespace App\Models\Enums;

enum PropertyType: string
{
    case Apartment = 'apartment';
    case House = 'house';
    case MultiFamily = 'multi_family';
    case Commercial = 'commercial';
    case MixedUse = 'mixed_use';
}
