<?php

declare(strict_types=1);

namespace App\Enum;

enum Board: string
{
    case Commander = 'commander';
    case Main = 'main';
    case Side = 'side';
    /** Cartes à l'étude : ignorées par la légalité, les statistiques et les cartes manquantes. */
    case Maybe = 'maybe';
}
