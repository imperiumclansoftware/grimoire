<?php

declare(strict_types=1);

namespace App\Deck;

use App\Enum\Board;

/** Lit une liste texte (MTGO, Arena, Moxfield, Archidekt…) : « 4 Lightning Bolt (2X2) 117 ». */
final class DeckListParser
{
    private const int MAX_LINES = 1000;

    private const array SECTIONS = [
        'deck' => Board::Main, 'main' => Board::Main, 'maindeck' => Board::Main, 'mainboard' => Board::Main,
        'sideboard' => Board::Side, 'side' => Board::Side, 'reserve' => Board::Side, 'réserve' => Board::Side,
        'commander' => Board::Commander, 'commanders' => Board::Commander, 'commandant' => Board::Commander,
        'maybeboard' => Board::Maybe, 'considering' => Board::Maybe, 'à l\'étude' => Board::Maybe,
    ];

    /** @return list<array{line: int, quantity: int, name: string, set: string, number: string, board: Board}> */
    public function parse(string $text): array
    {
        $board = Board::Main;
        $entries = [];
        $sectioned = false;
        foreach (\array_slice(preg_split('/\R/', $text) ?: [], 0, self::MAX_LINES) as $index => $raw) {
            $line = trim($raw);
            if ('' === $line) {
                // Liste MTGO sans titres : la réserve suit une ligne vide.
                if (!$sectioned && [] !== $entries) {
                    $board = Board::Side;
                }
                continue;
            }
            $title = mb_strtolower(trim((string) preg_replace('/\s*\(\d+\)$/', '', trim($line, "/#: \t"))));
            if (isset(self::SECTIONS[$title])) {
                $board = self::SECTIONS[$title];
                $sectioned = true;
                continue;
            }
            if (str_starts_with($line, '//') || str_starts_with($line, '#')) {
                continue;
            }
            $target = $board;
            if (1 === preg_match('/^SB:\s*/i', $line, $m)) {
                $line = substr($line, \strlen($m[0]));
                $target = Board::Side;
            }
            if (1 !== preg_match('/^(?:(\d{1,3})\s*x?\s+)?(.+?)(?:\s+[(\[]([A-Za-z0-9]{2,10})[)\]](?:\s+([A-Za-z0-9★†-]+))?)?(?:\s+\*[A-Z]+\*)?(?:\s+\[[^\]]*\])?(?:\s+\^.*\^)?$/u', $line, $m)) {
                continue;
            }
            $entries[] = [
                'line' => $index + 1,
                'quantity' => max(1, (int) ('' === $m[1] ? '1' : $m[1])),
                'name' => $m[2],
                'set' => strtolower($m[3] ?? ''),
                'number' => $m[4] ?? '',
                'board' => $target,
            ];
        }

        return $entries;
    }
}
