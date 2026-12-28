<?php

declare(strict_types=1);

namespace App\Enum;

/** Les valeurs (hors « casual ») sont les clés de légalité de Scryfall. */
enum DeckFormat: string
{
    case Casual = 'casual';
    case Commander = 'commander';
    case Duel = 'duel';
    case Standard = 'standard';
    case Pioneer = 'pioneer';
    case Modern = 'modern';
    case Legacy = 'legacy';
    case Vintage = 'vintage';
    case Pauper = 'pauper';
    case Premodern = 'premodern';

    public function isSingleton(): bool
    {
        return self::Commander === $this || self::Duel === $this;
    }
}
