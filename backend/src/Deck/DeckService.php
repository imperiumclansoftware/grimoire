<?php

declare(strict_types=1);

namespace App\Deck;

use App\Catalog\CardNameLookup;
use App\Catalog\CardView;
use App\Entity\Card;
use App\Entity\CardPrint;
use App\Entity\Deck;
use App\Entity\DeckCard;
use App\Entity\User;
use App\Enum\Board;
use App\Repository\DeckRepository;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DeckService
{
    public const int MAX_DECKS = 500;
    public const int MAX_ENTRIES = 600;

    public function __construct(
        private Connection $db,
        private EntityManagerInterface $em,
        private DeckRepository $decks,
        private DeckRules $rules,
        private DeckListParser $parser,
    ) {
    }

    /**
     * Decks de l'utilisateur, ou decks partagés par les autres.
     *
     * @return list<array<string, mixed>>
     */
    public function list(Uuid $userId, bool $sharedByOthers = false): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT d.id, d.name, d.format, d.shared, d.updated_at, u.display_name AS owner,
                COALESCE(SUM(dc.quantity) FILTER (WHERE dc.board IN (\'main\', \'commander\')), 0) AS cards,
                COALESCE(STRING_AGG(DISTINCT c.color_identity, \'\') FILTER (WHERE dc.board <> \'maybe\'), \'\') AS identity,
                (SELECT COALESCE(cp.image, dp.image) FROM deck_card x JOIN card xc ON xc.id = x.card_id LEFT JOIN card_print cp ON cp.id = x.print_id LEFT JOIN card_print dp ON dp.id = xc.default_print_id
                    WHERE x.deck_id = d.id AND x.board <> \'maybe\' ORDER BY (x.board = \'commander\') DESC, (xc.type_line LIKE \'%Land%\'), xc.cmc DESC, xc.name LIMIT 1) AS cover
             FROM deck d JOIN app_user u ON u.id = d.owner_id LEFT JOIN deck_card dc ON dc.deck_id = d.id LEFT JOIN card c ON c.id = dc.card_id
             WHERE '.($sharedByOthers ? 'd.owner_id <> :user AND d.shared' : 'd.owner_id = :user').'
             GROUP BY d.id, u.display_name ORDER BY d.updated_at DESC LIMIT '.self::MAX_DECKS,
            ['user' => (string) $userId],
        );

        return array_map(static fn (Row $r): array => [
            'id' => $r->str('id'), 'name' => $r->str('name'), 'format' => $r->str('format'), 'shared' => $r->bool('shared'), 'owner' => $r->str('owner'),
            'updatedAt' => str_replace(' ', 'T', $r->str('updated_at')).'Z', 'cards' => $r->int('cards'),
            'colors' => implode('', array_filter(str_split('WUBRG'), static fn (string $c): bool => str_contains($r->str('identity'), $c))), 'cover' => $r->strOrNull('cover'),
        ], Row::all($rows));
    }

    /** @return array<string, mixed> */
    public function view(Deck $deck, User $viewer): array
    {
        $this->decks->hydrateCards($deck);
        $params = ['deck' => (string) $deck->getId(), 'user' => (string) $viewer->getId()];
        $rows = Row::all($this->db->fetchAllAssociative(
            'SELECT dc.board, dc.quantity, (dc.print_id IS NOT NULL) AS print_chosen, '.CardView::COLUMNS.',
                (SELECT COALESCE(SUM(i.quantity), 0) FROM collection_item i JOIN card_print ip ON ip.id = i.print_id WHERE i.owner_id = :user AND ip.card_id = c.id) AS owned,
                (SELECT MIN(LEAST(x.price_eur, x.price_eur_foil)) FROM card_print x WHERE x.card_id = c.id) AS cheapest
             FROM deck_card dc JOIN card c ON c.id = dc.card_id JOIN card_print p ON p.id = COALESCE(dc.print_id, c.default_print_id)
             WHERE dc.deck_id = :deck ORDER BY c.cmc, c.name', $params));

        $needed = $cheapest = $owned = $cards = [];
        foreach ($rows as $r) {
            $id = $r->str('card_id');
            $cards[] = [
                'board' => $r->str('board'), 'quantity' => $r->int('quantity'), 'printChosen' => $r->bool('print_chosen'), 'owned' => $r->int('owned'), 'card' => CardView::summary($r),
            ];
            if (Board::Maybe->value !== $r->str('board') && !str_contains($r->str('type_line'), 'Basic Land')) {
                $needed[$id] = ($needed[$id] ?? 0) + $r->int('quantity');
                $owned[$id] = $r->int('owned');
                $cheapest[$id] = $r->floatOrNull('cheapest');
            }
        }

        return [
            'id' => (string) $deck->getId(),
            'name' => $deck->getName(),
            'format' => $deck->getFormat()->value,
            'description' => $deck->getDescription(),
            'shared' => $deck->isShared(),
            'owner' => $deck->getOwner()->getDisplayName(),
            'editable' => $deck->getOwner()->getId()->equals($viewer->getId()),
            'cards' => $cards,
            'issues' => $this->rules->check($deck->getFormat(), array_map(self::entry(...), $deck->getCards())),
            'missing' => $this->missing($needed, $owned, $cheapest),
        ];
    }

    /**
     * Remplace ou complète le deck depuis une liste texte.
     *
     * @return array{added: int, unknown: list<string>}
     */
    public function importList(Deck $deck, string $text, bool $replace): array
    {
        $this->decks->hydrateCards($deck);
        $entries = $this->parser->parse($text);
        $found = $this->resolve($entries);
        if ($replace) {
            $deck->clear();
        }
        $added = 0;
        $unknown = [];
        foreach ($entries as $entry) {
            $match = $found[$entry['line']] ?? null;
            $card = null === $match ? null : $this->em->find(Card::class, Uuid::fromString($match['card']));
            if (null === $match || null === $card || \count($deck->getCards()) >= self::MAX_ENTRIES) {
                $unknown[] = $entry['name'];
                continue;
            }
            $print = null === $match['print'] ? null : $this->em->getReference(CardPrint::class, Uuid::fromString($match['print']));
            $current = $deck->findCard($card, $entry['board'])?->getQuantity() ?? 0;
            $deck->setCard($card, $entry['board'], min(999, $current + $entry['quantity']), $print);
            $added += $entry['quantity'];
        }
        $this->em->flush();

        return ['added' => $added, 'unknown' => $unknown];
    }

    /** Format texte relu par Arena, Moxfield, Archidekt et Grimoire. */
    public function exportList(Deck $deck): string
    {
        $this->decks->hydrateCards($deck);
        $titles = [Board::Commander->value => 'Commander', Board::Main->value => 'Deck', Board::Side->value => 'Sideboard', Board::Maybe->value => 'Maybeboard'];
        $blocks = [];
        foreach ($titles as $board => $title) {
            $lines = [];
            foreach ($deck->getCards() as $entry) {
                if ($entry->getBoard()->value === $board) {
                    $print = $entry->getPrint();
                    $lines[] = $entry->getQuantity().' '.$entry->getCard()->getName().(null === $print ? '' : \sprintf(' (%s) %s', strtoupper($print->getSetCode()), $print->getCollectorNumber()));
                }
            }
            if ([] !== $lines) {
                sort($lines, \SORT_NATURAL);
                $blocks[] = $title."\n".implode("\n", $lines);
            }
        }

        return implode("\n\n", $blocks)."\n";
    }

    public function duplicate(Deck $source, User $owner): Deck
    {
        $this->decks->hydrateCards($source);
        $copy = new Deck($owner, mb_substr($source->getName().' (copie)', 0, 120), $source->getFormat(), $source->getDescription());
        foreach ($source->getCards() as $entry) {
            $copy->setCard($entry->getCard(), $entry->getBoard(), $entry->getQuantity(), $entry->getPrint());
        }
        $this->em->persist($copy);
        $this->em->flush();

        return $copy;
    }

    /**
     * @param array<string, int>    $needed
     * @param array<string, int>    $owned
     * @param array<string, ?float> $cheapest
     *
     * @return array{count: int, cost: float, unpriced: int, cards: array<string, int>}
     */
    private function missing(array $needed, array $owned, array $cheapest): array
    {
        $cards = [];
        $cost = 0.0;
        $unpriced = 0;
        foreach ($needed as $id => $quantity) {
            $lack = $quantity - $owned[$id];
            if ($lack <= 0) {
                continue;
            }
            $cards[$id] = $lack;
            $price = $cheapest[$id];
            null === $price ? $unpriced += $lack : $cost += $lack * $price;
        }

        return ['count' => array_sum($cards), 'cost' => round($cost, 2), 'unpriced' => $unpriced, 'cards' => $cards];
    }

    /**
     * @param list<array{line: int, quantity: int, name: string, set: string, number: string, board: Board}> $entries
     *
     * @return array<int, array{card: string, print: ?string}>
     */
    private function resolve(array $entries): array
    {
        $payload = array_map(static fn (array $e): array => [
            'line' => $e['line'], 'name' => mb_strtolower((string) preg_replace('#\s*/{1,2}\s*#', ' // ', $e['name'])), 'set_key' => $e['set'], 'number' => $e['number'],
        ], $entries);
        // Nom anglais, français, ou face avant seule (« Delver of Secrets »).
        $rows = $this->db->fetchAllAssociative(
            'WITH r AS MATERIALIZED (SELECT * FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS x(line int, name text, set_key text, number text)),
                named AS MATERIALIZED ('.CardNameLookup::sql('r').')
            SELECT DISTINCT ON (r.line) r.line, c.id AS card_id, p.id AS print_id
            FROM named n JOIN r ON r.line = n.line JOIN card c ON c.id = n.card_id
            LEFT JOIN card_print p ON p.card_id = c.id AND r.set_key <> \'\' AND p.set_code = r.set_key AND (r.number = \'\' OR p.collector_number = r.number)
            ORDER BY r.line, (n.name_rank > 0), (p.id IS NULL), p.special, c.edhrec_rank NULLS LAST',
            ['rows' => json_encode($payload, \JSON_THROW_ON_ERROR)],
        );
        $found = [];
        foreach (Row::all($rows) as $row) {
            $found[$row->int('line')] = ['card' => $row->str('card_id'), 'print' => $row->strOrNull('print_id')];
        }

        return $found;
    }

    private static function entry(DeckCard $entry): DeckEntry
    {
        $card = $entry->getCard();

        return new DeckEntry((string) $card->getId(), $card->getFrName() ?? $card->getName(), $entry->getBoard(), $entry->getQuantity(), $card->getTypeLine(), $card->getOracleText(), $card->getColorIdentity(), $card->getLegalities());
    }
}
