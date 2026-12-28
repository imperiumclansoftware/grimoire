<?php

declare(strict_types=1);

namespace App\Deck;

use App\Enum\Board;
use App\Enum\DeckFormat;

/** Contrôle d'un deck selon son format. Renvoie des constats lisibles, sans jamais bloquer la saisie. */
final class DeckRules
{
    /**
     * @param list<DeckEntry> $entries
     *
     * @return list<array{level: 'error'|'warning', message: string, cardId: ?string}>
     */
    public function check(DeckFormat $format, array $entries): array
    {
        if (DeckFormat::Casual === $format) {
            return [];
        }
        $played = array_values(array_filter($entries, static fn (DeckEntry $e): bool => Board::Maybe !== $e->board));
        $count = static fn (Board ...$boards): int => array_sum(array_map(
            static fn (DeckEntry $e): int => \in_array($e->board, $boards, true) ? $e->quantity : 0, $played));

        $issues = [];
        $main = $count(Board::Main, Board::Commander);
        if ($format->isSingleton()) {
            if (100 !== $main) {
                $issues[] = self::error(\sprintf('Il faut exactement 100 cartes, commandant compris (%d actuellement).', $main));
            }
            if ($count(Board::Side) > 0) {
                $issues[] = self::warning('Ce format ne prévoit pas de réserve.');
            }
            $issues = [...$issues, ...$this->checkCommander($played)];
        } else {
            if ($main < 60) {
                $issues[] = self::error(\sprintf('Il faut au moins 60 cartes dans le deck (%d actuellement).', $main));
            }
            if ($count(Board::Side) > 15) {
                $issues[] = self::error(\sprintf('La réserve est limitée à 15 cartes (%d actuellement).', $count(Board::Side)));
            }
            if ($count(Board::Commander) > 0) {
                $issues[] = self::warning('Ce format ne prévoit pas de commandant.');
            }
        }

        return [...$issues, ...$this->checkCards($format, $played)];
    }

    /**
     * @param list<DeckEntry> $played
     *
     * @return list<array{level: 'error'|'warning', message: string, cardId: ?string}>
     */
    private function checkCommander(array $played): array
    {
        $commanders = array_values(array_filter($played, static fn (DeckEntry $e): bool => Board::Commander === $e->board));
        $total = array_sum(array_map(static fn (DeckEntry $e): int => $e->quantity, $commanders));
        if (0 === $total) {
            return [self::error('Aucun commandant désigné.')];
        }
        $issues = [];
        foreach ($commanders as $commander) {
            if (!$commander->canBeCommander()) {
                $issues[] = self::error(\sprintf('%s ne peut pas être commandant.', $commander->name), $commander->cardId);
            }
        }
        if ($total > 2 || 2 === $total && !array_all($commanders, static fn (DeckEntry $e): bool => $e->canPair())) {
            $issues[] = self::error('Un seul commandant est autorisé, sauf capacité de type « Partner ».');
        }

        $identity = implode('', array_map(static fn (DeckEntry $e): string => $e->colorIdentity, $commanders));
        foreach ($played as $entry) {
            $outside = array_diff(str_split($entry->colorIdentity), str_split($identity), ['']);
            if (Board::Commander !== $entry->board && [] !== $outside) {
                $issues[] = self::error(\sprintf('%s sort de l\'identité couleur du commandant.', $entry->name), $entry->cardId);
            }
        }

        return $issues;
    }

    /**
     * @param list<DeckEntry> $played
     *
     * @return list<array{level: 'error'|'warning', message: string, cardId: ?string}>
     */
    private function checkCards(DeckFormat $format, array $played): array
    {
        $copies = $byCard = [];
        foreach ($played as $entry) {
            $copies[$entry->cardId] = ($copies[$entry->cardId] ?? 0) + $entry->quantity;
            $byCard[$entry->cardId] = $entry;
        }
        $issues = [];
        foreach ($byCard as $id => $entry) {
            $status = $entry->legalities[$format->value] ?? 'not_legal';
            if ('banned' === $status) {
                $issues[] = self::error(\sprintf('%s est bannie.', $entry->name), $entry->cardId);
            } elseif (!\in_array($status, ['legal', 'restricted'], true)) {
                $issues[] = self::error(\sprintf('%s n\'est pas autorisée dans ce format.', $entry->name), $entry->cardId);
            }
            $limit = 'restricted' === $status ? 1 : $entry->ownCopyLimit() ?? ($format->isSingleton() ? 1 : 4);
            if ($copies[$id] > $limit) {
                $issues[] = self::error(\sprintf('%s : %d exemplaires, %d au maximum.', $entry->name, $copies[$id], $limit), $entry->cardId);
            }
        }

        return $issues;
    }

    /** @return array{level: 'error', message: string, cardId: ?string} */
    private static function error(string $message, ?string $cardId = null): array
    {
        return ['level' => 'error', 'message' => $message, 'cardId' => $cardId];
    }

    /** @return array{level: 'warning', message: string, cardId: ?string} */
    private static function warning(string $message): array
    {
        return ['level' => 'warning', 'message' => $message, 'cardId' => null];
    }
}
