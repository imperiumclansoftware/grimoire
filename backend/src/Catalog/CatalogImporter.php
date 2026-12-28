<?php

declare(strict_types=1);

namespace App\Catalog;

use Doctrine\DBAL\Connection;

/**
 * Importe les exports JSONL de Scryfall en SQL par lots. Chaque lot est passé en un seul paramètre JSON
 * (jsonb_to_recordset) et les lignes inchangées ne sont pas réécrites.
 */
final readonly class CatalogImporter
{
    private const int BATCH = 1000;

    private const array CARD_COLUMNS = [
        'id' => 'uuid', 'name' => 'text', 'search_text' => 'text', 'mana_cost' => 'text', 'cmc' => 'float8', 'type_line' => 'text',
        'oracle_text' => 'text', 'colors' => 'text', 'color_identity' => 'text', 'legalities' => 'jsonb', 'edhrec_rank' => 'int', 'extra' => 'bool',
    ];
    private const array PRINT_COLUMNS = [
        'id' => 'uuid', 'card_id' => 'uuid', 'set_code' => 'text', 'set_name' => 'text', 'collector_number' => 'text', 'released_at' => 'date',
        'rarity' => 'text', 'lang' => 'text', 'finishes' => 'jsonb', 'image' => 'text', 'image_back' => 'text',
        'price_eur' => 'numeric', 'price_eur_foil' => 'numeric', 'special' => 'bool',
    ];

    public function __construct(private Connection $db, private ScryfallCardMapper $mapper)
    {
    }

    /**
     * Fichier « default_cards » : cartes, impressions et prix.
     *
     * @param callable(int): void $progress
     */
    public function importDefault(string $path, callable $progress): int
    {
        $seen = [];
        $cards = $prints = [];
        $count = 0;
        foreach ($this->lines($path) as $line) {
            $c = $this->decode($line);
            if (null === $c || !$this->mapper->isPhysical($c)) {
                continue;
            }
            $oracleId = (string) $this->mapper->oracleId($c);
            if (!isset($seen[$oracleId])) {
                $seen[$oracleId] = true;
                $cards[] = $this->mapper->card($c);
            }
            $prints[] = $this->mapper->print($c);
            ++$count;
            if (\count($prints) >= self::BATCH) {
                $this->flushDefault($cards, $prints);
                $cards = $prints = [];
                $progress($count);
            }
        }
        $this->flushDefault($cards, $prints);
        $progress($count);

        return $count;
    }

    /**
     * Fichier « all_cards » : seules les versions françaises sont lues, puis rattachées à l'impression (extension, numéro).
     *
     * @param callable(int): void $progress
     */
    public function importFrench(string $path, callable $progress): int
    {
        /** @var array<string, array{date: string, name: string, text: ?string}> $latest */
        $latest = [];
        $rows = [];
        $count = 0;
        foreach ($this->lines($path) as $line) {
            // Filtre textuel avant json_decode : 9 lignes sur 10 sont dans une autre langue.
            if (!str_contains($line, '"lang":"fr"')) {
                continue;
            }
            $c = $this->decode($line);
            if (null === $c || 'fr' !== ($c['lang'] ?? null) || !$this->mapper->isPhysical($c)) {
                continue;
            }
            $row = $this->mapper->french($c);
            $rows[] = $row;
            $oracleId = (string) $this->mapper->oracleId($c);
            $date = \is_string($c['released_at'] ?? null) ? $c['released_at'] : '';
            if (null !== $row['fr_name'] && $date >= ($latest[$oracleId]['date'] ?? '')) {
                $latest[$oracleId] = ['date' => $date, 'name' => $row['fr_name'], 'text' => $this->mapper->frenchText($c)];
            }
            ++$count;
            if (\count($rows) >= self::BATCH) {
                $this->flushFrench($rows);
                $rows = [];
                $progress($count);
            }
        }
        $this->flushFrench($rows);
        $this->flushFrenchCards($latest);
        $progress($count);

        return $count;
    }

    /** Recalcule l'impression par défaut de chaque carte : normale, avec prix, la plus récente. */
    public function refreshDefaults(): void
    {
        $this->db->executeStatement(<<<'SQL'
            UPDATE card SET default_print_id = best.id
            FROM (
                SELECT DISTINCT ON (card_id) card_id, id FROM card_print
                ORDER BY card_id, special, (image IS NULL), (price_eur IS NULL), released_at DESC, set_code, collector_number
            ) best
            WHERE best.card_id = card.id AND card.default_print_id IS DISTINCT FROM best.id
            SQL);
        $this->db->executeStatement('ANALYZE card, card_print');
    }

    public function lastVersion(string $source): ?string
    {
        $version = $this->db->fetchOne('SELECT version FROM catalog_sync WHERE source = ?', [$source]);

        return \is_string($version) ? $version : null;
    }

    public function isOlderThan(string $source, int $days): bool
    {
        return false === $this->db->fetchOne(
            'SELECT 1 FROM catalog_sync WHERE source = ? AND finished_at > NOW() - make_interval(days => ?)',
            [$source, $days],
        );
    }

    public function markDone(string $source, string $version, int $count): void
    {
        $this->db->executeStatement(
            'INSERT INTO catalog_sync (source, version, finished_at, row_count) VALUES (?, ?, NOW(), ?)
             ON CONFLICT (source) DO UPDATE SET version = EXCLUDED.version, finished_at = EXCLUDED.finished_at, row_count = EXCLUDED.row_count',
            [$source, $version, $count],
        );
    }

    /**
     * @param list<array<string, mixed>> $cards
     * @param list<array<string, mixed>> $prints
     */
    private function flushDefault(array $cards, array $prints): void
    {
        $this->db->transactional(function () use ($cards, $prints): void {
            // search_text contient aussi le nom français : il n'est reconstruit que si le nom anglais change.
            $this->upsert('card', self::CARD_COLUMNS, $cards, ['search_text' => "t.search_text = EXCLUDED.search_text OR t.search_text LIKE EXCLUDED.search_text || ' | %'"]);
            $this->upsert('card_print', self::PRINT_COLUMNS, $prints);
        });
    }

    /**
     * @param array<string, string>      $columns
     * @param list<array<string, mixed>> $rows
     * @param array<string, string>      $keepIf  colonne => condition SQL sous laquelle la valeur existante est conservée
     */
    private function upsert(string $table, array $columns, array $rows, array $keepIf = []): void
    {
        if ([] === $rows) {
            return;
        }
        $names = implode(', ', array_keys($columns));
        $types = implode(', ', array_map(static fn (string $n, string $t): string => "$n $t", array_keys($columns), $columns));
        $mutable = array_values(array_diff(array_keys($columns), ['id']));
        $values = array_map(static fn (string $n): string => isset($keepIf[$n]) ? "CASE WHEN {$keepIf[$n]} THEN t.$n ELSE EXCLUDED.$n END" : "EXCLUDED.$n", $mutable);
        $set = implode(', ', array_map(static fn (string $n, string $v): string => "$n = $v", $mutable, $values));
        $current = implode(', ', array_map(static fn (string $n): string => "t.$n", $mutable));

        $this->db->executeStatement(
            "INSERT INTO $table AS t ($names) SELECT $names FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS r($types)
             ON CONFLICT (id) DO UPDATE SET $set WHERE ($current) IS DISTINCT FROM (".implode(', ', $values).')',
            ['rows' => json_encode($rows, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION)],
        );
    }

    /** @param list<array<string, mixed>> $rows */
    private function flushFrench(array $rows): void
    {
        if ([] === $rows) {
            return;
        }
        $this->db->executeStatement(<<<'SQL'
            UPDATE card_print p SET fr_id = r.fr_id, fr_name = r.fr_name, fr_image = r.fr_image, fr_image_back = r.fr_image_back
            FROM jsonb_to_recordset(CAST(:rows AS jsonb))
                AS r(fr_id uuid, set_code text, collector_number text, fr_name text, fr_image text, fr_image_back text)
            WHERE p.set_code = r.set_code AND p.collector_number = r.collector_number
                AND (p.fr_id, p.fr_name, p.fr_image, p.fr_image_back) IS DISTINCT FROM (r.fr_id, r.fr_name, r.fr_image, r.fr_image_back)
            SQL, ['rows' => json_encode($rows, \JSON_THROW_ON_ERROR)]);
    }

    /** @param array<string, array{date: string, name: string, text: ?string}> $latest */
    private function flushFrenchCards(array $latest): void
    {
        foreach (array_chunk($latest, self::BATCH, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $id => $fr) {
                $rows[] = ['id' => $id, 'fr_name' => $fr['name'], 'fr_text' => $fr['text'], 'fr_search' => TextNormalizer::normalize($fr['name'])];
            }
            $this->db->executeStatement(<<<'SQL'
                UPDATE card c SET fr_name = r.fr_name, fr_text = r.fr_text,
                    search_text = split_part(c.search_text, ' | ', 1) || ' | ' || r.fr_search
                FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS r(id uuid, fr_name text, fr_text text, fr_search text)
                WHERE c.id = r.id AND (c.fr_name, c.fr_text) IS DISTINCT FROM (r.fr_name, r.fr_text)
                SQL, ['rows' => json_encode($rows, \JSON_THROW_ON_ERROR)]);
        }
    }

    /** @return iterable<string> */
    private function lines(string $path): iterable
    {
        $file = gzopen($path, 'r'); // lit aussi les fichiers non compressés
        if (false === $file) {
            throw new \RuntimeException('Fichier Scryfall illisible.');
        }
        try {
            while (false !== $line = gzgets($file)) {
                yield $line;
            }
        } finally {
            gzclose($file);
        }
    }

    /** @return array<mixed>|null */
    private function decode(string $line): ?array
    {
        $data = json_decode(rtrim($line, "\r\n,"), true);

        return \is_array($data) && isset($data['id']) ? $data : null;
    }
}
