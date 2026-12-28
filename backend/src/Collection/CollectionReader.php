<?php

declare(strict_types=1);

namespace App\Collection;

use App\Catalog\CardView;
use App\Catalog\PriceHistory;
use App\Catalog\TextNormalizer;
use App\Dto\CollectionQuery;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** Lectures de la collection. Le propriétaire est toujours filtré dans la requête SQL. */
final readonly class CollectionReader
{
    private const string FROM = 'FROM collection_item i JOIN card_print p ON p.id = i.print_id JOIN card c ON c.id = p.card_id LEFT JOIN storage_location l ON l.id = i.location_id WHERE i.owner_id = :owner';

    public function __construct(private Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function page(Uuid $ownerId, CollectionQuery $query, bool $showLocations = true): array
    {
        $where = '';
        $params = ['owner' => (string) $ownerId];
        $name = TextNormalizer::normalize($query->q);
        if ('' !== $name) {
            $where .= \strlen($name) < 3 ? ' AND c.search_text LIKE :like' : ' AND (c.search_text LIKE :like OR :name <% c.search_text)';
            $params += ['like' => "%$name%"] + (\strlen($name) < 3 ? [] : ['name' => $name]);
        }
        if ('C' === $query->colors) {
            $where .= " AND c.colors = ''";
        } elseif ('' !== $query->colors) {
            foreach (array_unique(str_split($query->colors)) as $n => $color) {
                $where .= " AND c.colors LIKE :color$n";
                $params["color$n"] = "%$color%";
            }
        }
        foreach (['rarity' => 'p.rarity', 'set' => 'p.set_code', 'finish' => 'i.finish'] as $key => $column) {
            $value = match ($key) {
                'rarity' => $query->rarity, 'set' => $query->set, 'finish' => $query->finish,
            };
            if ('' !== $value) {
                $where .= " AND $column = :$key";
                $params[$key] = $value;
            }
        }
        if ($showLocations && 'none' === $query->location) {
            $where .= ' AND i.location_id IS NULL';
        } elseif ($showLocations && '' !== $query->location) {
            $where .= ' AND i.location_id = :location';
            $params['location'] = $query->location;
        }

        $price = PriceHistory::UNIT_PRICE;
        $order = match ($query->sort) {
            'price' => "$price DESC NULLS LAST, c.name",
            'recent' => 'i.id DESC',
            'set' => 'p.released_at DESC, p.set_code, LENGTH(p.collector_number), p.collector_number',
            'quantity' => 'i.quantity DESC, c.name',
            default => 'COALESCE(p.fr_name, c.fr_name, c.name), p.released_at DESC',
        };
        $totals = new Row($this->db->fetchAssociative("SELECT COUNT(*) AS lots, COALESCE(SUM(i.quantity), 0) AS cards, COALESCE(SUM(i.quantity * $price), 0) AS value ".self::FROM.$where, $params) ?: []);
        $rows = $this->db->fetchAllAssociative(
            'SELECT i.id AS item_id, i.quantity, i.finish, i.lang, i.condition, i.location_id, l.name AS location_name, '."$price AS unit_price, ".CardView::COLUMNS.' '.self::FROM."$where ORDER BY $order, i.id LIMIT ".CollectionQuery::PAGE_SIZE.' OFFSET '.(($query->page - 1) * CollectionQuery::PAGE_SIZE),
            $params,
        );

        return [
            'items' => array_map(static fn (Row $r): array => [
                'id' => $r->str('item_id'),
                'card' => CardView::summary($r),
                'quantity' => $r->int('quantity'),
                'finish' => $r->str('finish'),
                'lang' => $r->str('lang'),
                'condition' => $r->str('condition'),
                // Le rangement physique ne regarde que le propriétaire.
                'locationId' => $showLocations ? $r->strOrNull('location_id') : null,
                'locationName' => $showLocations ? $r->strOrNull('location_name') : null,
                'unitPrice' => $r->floatOrNull('unit_price'),
            ], Row::all($rows)),
            'total' => $totals->int('lots'),
            'cards' => $totals->int('cards'),
            'value' => $totals->float('value'),
            'page' => $query->page,
            'pageSize' => CollectionQuery::PAGE_SIZE,
        ];
    }

    /** @return array<string, mixed> */
    public function stats(Uuid $ownerId): array
    {
        $params = ['owner' => (string) $ownerId];
        $price = PriceHistory::UNIT_PRICE;
        $total = new Row($this->db->fetchAssociative(
            "SELECT COALESCE(SUM(i.quantity), 0) AS cards, COUNT(DISTINCT p.card_id) AS unique_cards, COALESCE(SUM(i.quantity * $price), 0) AS value,
                COALESCE(SUM(i.quantity) FILTER (WHERE $price IS NULL), 0) AS unpriced ".self::FROM, $params) ?: []);
        $colors = $this->db->fetchAllAssociative(
            "SELECT CASE WHEN c.type_line LIKE '%Land%' THEN 'L' WHEN c.colors = '' THEN 'C' WHEN LENGTH(c.colors) > 1 THEN 'M' ELSE c.colors END AS label, SUM(i.quantity) AS n ".self::FROM.' GROUP BY 1', $params);
        $rarities = $this->db->fetchAllAssociative('SELECT p.rarity AS label, SUM(i.quantity) AS n '.self::FROM.' GROUP BY 1', $params);
        $top = $this->db->fetchAllAssociative(
            "SELECT i.quantity, i.finish, $price AS unit_price, ".CardView::COLUMNS.' '.self::FROM." AND $price IS NOT NULL ORDER BY $price DESC LIMIT 10", $params);
        $history = $this->db->fetchAllAssociative('SELECT day, total_eur, card_count FROM collection_value WHERE owner_id = :owner ORDER BY day DESC LIMIT 365', $params);
        $count = static fn (Row $r): array => ['label' => $r->str('label'), 'count' => $r->int('n')];

        return [
            'cards' => $total->int('cards'),
            'uniqueCards' => $total->int('unique_cards'),
            'value' => $total->float('value'),
            'unpriced' => $total->int('unpriced'),
            'colors' => array_map($count, Row::all($colors)),
            'rarities' => array_map($count, Row::all($rarities)),
            'top' => array_map(static fn (Row $r): array => [
                'card' => CardView::summary($r), 'quantity' => $r->int('quantity'), 'finish' => $r->str('finish'), 'unitPrice' => $r->float('unit_price'),
            ], Row::all($top)),
            'history' => array_map(static fn (Row $r): array => ['day' => $r->str('day'), 'value' => $r->float('total_eur'), 'cards' => $r->int('card_count')], Row::all(array_reverse($history))),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function locations(Uuid $ownerId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT l.id, l.name, l.kind, COALESCE(SUM(i.quantity), 0) AS cards FROM storage_location l LEFT JOIN collection_item i ON i.location_id = l.id WHERE l.owner_id = ? GROUP BY l.id ORDER BY LOWER(l.name)',
            [(string) $ownerId],
        );

        return array_map(static fn (Row $r): array => ['id' => $r->str('id'), 'name' => $r->str('name'), 'kind' => $r->str('kind'), 'cards' => $r->int('cards')], Row::all($rows));
    }

    /** @return iterable<Row> */
    public function export(Uuid $ownerId): iterable
    {
        $result = $this->db->executeQuery(
            'SELECT i.quantity, i.finish, i.lang, i.condition, l.name AS location_name, c.name, p.set_code, p.set_name, p.collector_number, p.rarity, p.id AS print_id, '.PriceHistory::UNIT_PRICE.' AS unit_price '.self::FROM.' ORDER BY c.name, p.set_code',
            ['owner' => (string) $ownerId],
        );
        foreach ($result->iterateAssociative() as $row) {
            yield new Row($row);
        }
    }
}
