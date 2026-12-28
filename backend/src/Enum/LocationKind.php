<?php

declare(strict_types=1);

namespace App\Enum;

enum LocationKind: string
{
    case Binder = 'binder';
    case Box = 'box';
    case Deck = 'deck';
    case Other = 'other';
}
