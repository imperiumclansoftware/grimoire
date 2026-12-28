<?php

declare(strict_types=1);

namespace App\Enum;

/** Échelle Cardmarket, la plus répandue en Europe. */
enum Condition: string
{
    case Mint = 'MT';
    case NearMint = 'NM';
    case Excellent = 'EX';
    case Good = 'GD';
    case LightPlayed = 'LP';
    case Played = 'PL';
    case Poor = 'PO';
}
