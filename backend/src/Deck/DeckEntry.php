<?php

declare(strict_types=1);

namespace App\Deck;

use App\Enum\Board;

/** Ce que les règles de construction ont besoin de savoir d'une carte : sans base de données, donc testable seul. */
final readonly class DeckEntry
{
    /** @param array<string, string> $legalities */
    public function __construct(
        public string $cardId,
        public string $name,
        public Board $board,
        public int $quantity,
        public string $typeLine = '',
        public string $oracleText = '',
        public string $colorIdentity = '',
        public array $legalities = [],
    ) {
    }

    public function isBasicLand(): bool
    {
        return 1 === preg_match('/\bBasic\b.*\bLand\b/', $this->typeLine);
    }

    /** Nombre d'exemplaires autorisé par le texte de la carte (« A deck can have any number… », « up to seven… »). */
    public function ownCopyLimit(): ?int
    {
        if ($this->isBasicLand() || str_contains($this->oracleText, 'A deck can have any number of cards named')) {
            return \PHP_INT_MAX;
        }
        if (1 === preg_match('/A deck can have up to (\w+) cards named/', $this->oracleText, $m)) {
            return ['seven' => 7, 'nine' => 9][$m[1]] ?? null;
        }

        return null;
    }

    public function canBeCommander(): bool
    {
        $front = explode(' // ', $this->typeLine)[0];

        return str_contains($front, 'Legendary') && str_contains($front, 'Creature')
            || str_contains($front, 'Legendary') && 1 === preg_match('/\b(Vehicle|Spacecraft|Background)\b/', $front)
            || str_contains($this->oracleText, 'can be your commander');
    }

    /** Capacités permettant d'avoir deux commandants. La compatibilité exacte de la paire reste à la charge du joueur. */
    public function canPair(): bool
    {
        return 1 === preg_match("/\\bPartner\\b|Choose a Background|Friends forever|Doctor's companion|Time Lord Doctor|\\bBackground\\b/", $this->oracleText."\n".$this->typeLine);
    }
}
