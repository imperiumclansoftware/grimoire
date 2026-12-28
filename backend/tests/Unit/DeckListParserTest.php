<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Deck\DeckListParser;
use App\Enum\Board;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeckListParserTest extends TestCase
{
    #[DataProvider('lines')]
    public function testLine(string $line, int $quantity, string $name, string $set, string $number): void
    {
        $entry = (new DeckListParser())->parse($line)[0] ?? [];
        self::assertSame([$quantity, $name, $set, $number], [$entry['quantity'] ?? 0, $entry['name'] ?? '', $entry['set'] ?? '', $entry['number'] ?? '']);
    }

    /** @return iterable<array{string, int, string, string, string}> */
    public static function lines(): iterable
    {
        yield ['4 Lightning Bolt', 4, 'Lightning Bolt', '', ''];
        yield ['4x Lightning Bolt', 4, 'Lightning Bolt', '', ''];
        yield ['Sol Ring', 1, 'Sol Ring', '', ''];
        yield ['1 Sol Ring (C21) 263', 1, 'Sol Ring', 'c21', '263'];
        yield ['1 Sol Ring (PLST) C21-263 *F*', 1, 'Sol Ring', 'plst', 'C21-263'];
        yield ['1x Sol Ring (c21) 263 [Artifact]', 1, 'Sol Ring', 'c21', '263'];
        yield ['2 +2 Mace', 2, '+2 Mace', '', ''];
        yield ['1 Fire // Ice (MH2) 290', 1, 'Fire // Ice', 'mh2', '290'];
    }

    public function testBoards(): void
    {
        $parser = new DeckListParser();
        $boards = static fn (string $text): array => array_column($parser->parse($text), 'board');
        self::assertSame([Board::Commander, Board::Main, Board::Side], $boards("Commander\n1 Atraxa\n\nDeck\n1 Sol Ring\n\nSideboard (1)\n1 Forest"));
        self::assertSame([Board::Main, Board::Side], $boards("4 Forest\n\n2 Island"));
        self::assertSame([Board::Main, Board::Side], $boards("4 Forest\nSB: 2 Island"));
    }
}
