<?php

declare(strict_types=1);

namespace App\Enum;

enum Finish: string
{
    case Nonfoil = 'nonfoil';
    case Foil = 'foil';
    case Etched = 'etched';
}
