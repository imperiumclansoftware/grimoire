<?php

declare(strict_types=1);

namespace App\Catalog;

use App\Dto\CardSearchQuery;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class CardFinder
{
    public function __construct(private Connection $db)
    {
    }

    /** @return array{items: list<array<string, mixed>>, total: int, page: int, pageSize: int} */
    public function search(CardSearchQuery $query, Uuid $userId): array
    {
        $where = [];
        $params = ['user' => (string) $userId];
        if (!$query->extras) {
            $where[] = 'NOT c.extra';
        }

        $name = TextNormalizer::normalize($query->q);
        if ('' !== $name) {
            // Sous-chaîne exacte, ou approximation par trigrammes (fautes de frappe) dès 3 lettres.
            $where[] = \strlen($name) < 3 ? "' ' || c.search_text LIKE :like" : '(c.search_text LIKE :like OR :name <% c.search_text)';
            $params['like'] = (\strlen($name) < 3 ? '% ' : '%').$name.'%'; // 1 ou 2 lettres : débuts de mots seulement
            $params['name'] = $name;
        }
        if ('' !== $query->text) {
            $where[] = '(c.oracle_text ILIKE :text OR c.fr_text ILIKE :text)';
            $params['text'] = '%'.addcslashes($query->text, '%_\\').'%';
        }
        if ('' !== $query->type) {
            $where[] = 'c.type_line ILIKE :type';
            $params['type'] = '%'.addcslashes($query->type, '%_\\').'%';
        }
        if ('C' === $query->colors) {
            $where[] = "c.colors = ''";
        } elseif ('' !== $query->colors) {
            foreach (array_unique(str_split($query->colors)) as $i => $color) {
                $where[] = "c.colors LIKE :color$i";
                $params["color$i"] = "%$color%";
            }
        }
        if (null !== $query->cmc) {
            // 7 = « 7 et plus »
            $where[] = $query->cmc >= 7 ? 'c.cmc >= :cmc' : 'c.cmc = :cmc';
            $params['cmc'] = $query->cmc;
        }
        if ('' !== $query->format) {
            $where[] = "c.legalities->>:format IN ('legal', 'restricted')";
            $params['format'] = $query->format;
        }
        if ($query->owned) {
            $where[] = 'EXISTS (SELECT 1 FROM collection_item oi JOIN card_print op ON op.id = oi.print_id WHERE oi.owner_id = :user AND op.card_id = c.id)';
        }

        // Sans critère d'impression : celle par défaut. Sinon, la plus récente qui correspond.
        if ('' === $query->set && '' === $query->rarity) {
            $join = 'JOIN card_print p ON p.id = c.default_print_id';
        } else {
            $conditions = [];
            foreach (['set' => ['set_code', $query->set], 'rarity' => ['rarity', $query->rarity]] as $key => [$column, $value]) {
                if ('' !== $value) {
                    $conditions[] = "x.$column = :$key";
                    $params[$key] = $value;
                }
            }
            $join = 'JOIN (SELECT DISTINCT ON (x.card_id) x.* FROM card_print x WHERE '.implode(' AND ', $conditions).' ORDER BY x.card_id, x.special, x.released_at DESC, x.collector_number) p ON p.card_id = c.id';
        }

        $order = match ($query->sort) {
            'name' => 'c.name',
            'cmc' => 'c.cmc, c.name',
            'price' => 'p.price_eur DESC NULLS LAST, c.name',
            'newest' => 'p.released_at DESC, c.name',
            default => ('' === $name ? '' : self::relevance()).'c.edhrec_rank NULLS LAST, c.name',
        };
        $sql = 'FROM card c '.$join.([] === $where ? '' : ' WHERE '.implode(' AND ', $where));
        $total = $this->db->fetchOne("SELECT COUNT(*) $sql", array_diff_key($params, $query->owned ? [] : ['user' => 1]));
        $rows = $this->db->fetchAllAssociative(
            'SELECT '.CardView::COLUMNS.", (SELECT COALESCE(SUM(i.quantity), 0) FROM collection_item i JOIN card_print ip ON ip.id = i.print_id WHERE i.owner_id = :user AND ip.card_id = c.id) AS owned
             $sql ORDER BY $order, c.id LIMIT ".CardSearchQuery::PAGE_SIZE.' OFFSET '.(($query->page - 1) * CardSearchQuery::PAGE_SIZE),
            $params,
        );

        return [
            'items' => array_map(static fn (Row $r): array => [...CardView::summary($r), 'owned' => $r->int('owned')], Row::all($rows)),
            'total' => is_numeric($total) ? (int) $total : 0,
            'page' => $query->page,
            'pageSize' => CardSearchQuery::PAGE_SIZE,
        ];
    }

    /** @return array<string, mixed>|null */
    public function detail(Uuid $cardId, Uuid $userId): ?array
    {
        $card = $this->db->fetchAssociative('SELECT '.CardView::COLUMNS.', c.oracle_text, c.fr_text, c.legalities FROM card c JOIN card_print p ON p.id = c.default_print_id WHERE c.id = ?', [(string) $cardId]);
        if (false === $card) {
            return null;
        }
        $row = new Row($card);
        $prints = $this->db->fetchAllAssociative(
            'SELECT '.CardView::COLUMNS.', (SELECT COALESCE(SUM(i.quantity), 0) FROM collection_item i WHERE i.owner_id = :user AND i.print_id = p.id) AS owned
             FROM card_print p JOIN card c ON c.id = p.card_id WHERE p.card_id = :card ORDER BY p.released_at DESC, p.set_code, p.special, LENGTH(p.collector_number), p.collector_number',
            ['user' => (string) $userId, 'card' => (string) $cardId],
        );

        return [
            ...CardView::summary($row),
            'text' => $row->str('oracle_text'),
            'frText' => $row->strOrNull('fr_text'),
            'legalities' => $row->json('legalities'),
            'prints' => array_map(static fn (Row $r): array => [...CardView::print($r), 'owned' => $r->int('owned')], Row::all($prints)),
        ];
    }

    /** @return list<array{code: string, name: string, year: string}> */
    public function sets(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT p.set_code, MIN(p.set_name) AS set_name, MIN(p.released_at) AS released_at FROM card_print p JOIN card c ON c.id = p.card_id WHERE NOT c.extra GROUP BY p.set_code ORDER BY MIN(p.released_at) DESC, p.set_code',
        );

        return array_map(static fn (Row $r): array => ['code' => $r->str('set_code'), 'name' => $r->str('set_name'), 'year' => substr($r->str('released_at'), 0, 4)], Row::all($rows));
    }

    /** Nom exact d'abord, puis début de nom, puis ressemblance. */
    private static function relevance(): string
    {
        return "(CASE WHEN :name IN (split_part(c.search_text, ' | ', 1), split_part(c.search_text, ' | ', 2)) THEN 3
            WHEN c.search_text LIKE :name || '%' OR c.search_text LIKE '% | ' || :name || '%' THEN 2
            WHEN c.search_text LIKE :like THEN 1 ELSE 0 END) DESC, word_similarity(:name, c.search_text) DESC, ";
    }
}
