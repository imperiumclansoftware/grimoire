<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Deck\DeckEntry;
use App\Deck\DeckRules;
use App\Enum\Board;
use App\Enum\DeckFormat;
use PHPUnit\Framework\TestCase;

final class DeckRulesTest extends TestCase
{
    public function testLegalSixtyCardDeck(): void
    {
        self::assertSame([], $this->check(DeckFormat::Modern, [
            $this->card('Éclair', 4), $this->card('Forêt', 46, type: 'Basic Land — Forest'),
            $this->card('Rats', 10, text: 'A deck can have any number of cards named Relentless Rats.'),
            $this->card('À l\'étude', 12, board: Board::Maybe, status: 'banned'),
        ]));
    }

    public function testCopiesAreCountedAcrossBoards(): void
    {
        $messages = $this->check(DeckFormat::Modern, [
            $this->card('Éclair', 3), $this->card('Éclair', 2, board: Board::Side), $this->card('Île enneigée', 57, type: 'Basic Snow Land — Island'),
        ]);
        self::assertSame(['Éclair : 5 exemplaires, 4 au maximum.'], $messages);
    }

    public function testRestrictedBannedAndSevenDwarves(): void
    {
        $messages = $this->check(DeckFormat::Vintage, [
            $this->card('Lotus', 2, status: 'restricted'), $this->card('Ante', 1, status: 'banned'),
            $this->card('Nains', 8, text: 'A deck can have up to seven cards named Seven Dwarves.'), $this->card('Plaine', 60, type: 'Basic Land — Plains'),
        ]);
        self::assertSame(['Lotus : 2 exemplaires, 1 au maximum.', 'Ante est bannie.', 'Nains : 8 exemplaires, 7 au maximum.'], $messages);
    }

    public function testCommander(): void
    {
        $forest = $this->card('Forêt', 99, type: 'Basic Land — Forest', identity: 'G');
        self::assertSame(['Aucun commandant désigné.'], $this->check(DeckFormat::Commander, [$forest, $this->card('Elfe', 1, identity: 'G')]));

        $chief = $this->card('Chef', 1, type: 'Legendary Creature — Elf', identity: 'G', board: Board::Commander);
        self::assertSame([], $this->check(DeckFormat::Commander, [$chief, $forest]));
        self::assertSame(['Éclair sort de l\'identité couleur du commandant.'], $this->check(DeckFormat::Commander, [
            $chief, $this->card('Forêt', 98, type: 'Basic Land — Forest', identity: 'G'), $this->card('Éclair', 1, identity: 'R'),
        ]));
    }

    public function testTwoCommandersNeedAPairingAbility(): void
    {
        $forest = $this->card('Forêt', 98, type: 'Basic Land — Forest', identity: 'G');
        $one = static fn (string $name, string $text): DeckEntry => new DeckEntry($name, $name, Board::Commander, 1, 'Legendary Creature — Elf', $text, 'G', ['commander' => 'legal']);
        self::assertSame([], $this->check(DeckFormat::Commander, [$one('A', 'Partner'), $one('B', 'Partner'), $forest]));
        self::assertCount(1, $this->check(DeckFormat::Commander, [$one('A', 'Partner'), $one('B', ''), $forest]));
    }

    /**
     * @param list<DeckEntry> $entries
     *
     * @return list<string>
     */
    private function check(DeckFormat $format, array $entries): array
    {
        return array_column((new DeckRules())->check($format, $entries), 'message');
    }

    private function card(string $name, int $quantity, Board $board = Board::Main, string $type = 'Creature', string $text = '', string $identity = '', string $status = 'legal'): DeckEntry
    {
        return new DeckEntry($name, $name, $board, $quantity, $type, $text, $identity, array_fill_keys(array_column(DeckFormat::cases(), 'value'), $status));
    }
}
