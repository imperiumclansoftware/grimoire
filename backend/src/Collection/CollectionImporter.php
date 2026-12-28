<?php

declare(strict_types=1);

namespace App\Collection;

use App\Catalog\CardNameLookup;
use App\Entity\StorageLocation;
use App\Entity\User;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class CollectionImporter
{
    public const int MAX_ROWS = 20000;
    private const int MAX_LOCATIONS = 200;
    private const int MAX_REPORTED = 200;

    public function __construct(
        private CsvFormat $csv,
        private CollectionStore $store,
        private Connection $db,
        private EntityManagerInterface $em,
    ) {
    }

    /** @return array{imported: int, lots: int, unknownCount: int, unknown: list<array{line: int, name: string}>} */
    public function import(User $owner, string $content): array
    {
        $rows = $this->csv->parse($content, self::MAX_ROWS);
        $found = [];
        foreach (array_chunk($rows, 1000) as $chunk) {
            $found += $this->resolve($chunk);
        }

        return $this->em->wrapInTransaction(function () use ($owner, $rows, $found): array {
            $locations = $this->locations($owner, array_column($rows, 'location'));
            $lots = $unknown = [];
            $imported = 0;
            foreach ($rows as $row) {
                $match = $found[$row['line']] ?? null;
                if (null === $match) {
                    $unknown[] = ['line' => $row['line'], 'name' => '' !== $row['name'] ? $row['name'] : trim($row['set'].' '.$row['number'])];
                    continue;
                }
                $lots[] = new Lot(Uuid::fromString($match['id']), $row['quantity'], $row['finish'], $match['french'] ? 'fr' : $row['lang'] ?? 'en', $row['condition'], $locations[mb_strtolower($row['location'])] ?? null);
                $imported += $row['quantity'];
            }
            $this->store->add($owner->getId(), $lots);

            return ['imported' => $imported, 'lots' => \count($lots), 'unknownCount' => \count($unknown), 'unknown' => \array_slice($unknown, 0, self::MAX_REPORTED)];
        });
    }

    /**
     * Du plus sûr au moins sûr : identifiant Scryfall, puis extension + numéro, puis nom + extension, puis nom seul.
     *
     * @param list<array{line: int, name: string, set: string, number: string, scryfall: string, quantity: int, finish: mixed, lang: ?string, condition: mixed, location: string}> $rows
     *
     * @return array<int, array{id: string, french: bool}>
     */
    private function resolve(array $rows): array
    {
        $payload = array_map(static fn (array $r): array => [
            'line' => $r['line'], 'name' => mb_strtolower($r['name']), 'set_key' => $r['set'], 'number' => $r['number'],
            'scryfall' => Uuid::isValid($r['scryfall']) ? $r['scryfall'] : null,
        ], $rows);
        $matches = $this->db->fetchAllAssociative(
            'WITH r AS MATERIALIZED (
                SELECT * FROM jsonb_to_recordset(CAST(:rows AS jsonb)) AS x(line int, name text, set_key text, number text, scryfall uuid)
            ), exact AS MATERIALIZED (
                SELECT r.line, p.id, FALSE AS french, 1 AS rank FROM r JOIN card_print p ON p.id = r.scryfall
                UNION ALL
                SELECT r.line, p.id, p.lang <> \'fr\', 1 FROM r JOIN card_print p ON p.fr_id = r.scryfall
                UNION ALL
                SELECT r.line, p.id, FALSE, 2 FROM r JOIN card_print p ON p.set_code = r.set_key AND p.collector_number = r.number
            ), rest AS MATERIALIZED (
                SELECT line, name, set_key FROM r WHERE name <> \'\' AND line NOT IN (SELECT line FROM exact)
            ), named AS MATERIALIZED ('.CardNameLookup::sql('rest').'), hits AS (
                SELECT line, id, french, rank, 0 AS name_rank, FALSE AS special FROM exact
                UNION ALL
                SELECT n.line, p.id, FALSE, CASE WHEN p.set_code = rest.set_key OR LOWER(p.set_name) = rest.set_key THEN 3 WHEN p.id = c.default_print_id THEN 4 ELSE 5 END, n.name_rank, p.special
                FROM named n JOIN rest ON rest.line = n.line JOIN card c ON c.id = n.card_id JOIN card_print p ON p.card_id = c.id
            )
            SELECT DISTINCT ON (line) line, id, french FROM hits ORDER BY line, rank, name_rank, special',
            ['rows' => json_encode($payload, \JSON_THROW_ON_ERROR)],
        );

        $found = [];
        foreach (Row::all($matches) as $row) {
            $found[$row->int('line')] = ['id' => $row->str('id'), 'french' => $row->bool('french')];
        }

        return $found;
    }

    /**
     * Crée les rangements cités qui n'existent pas encore.
     *
     * @param list<string> $names
     *
     * @return array<string, Uuid>
     */
    private function locations(User $owner, array $names): array
    {
        $known = [];
        foreach ($this->em->getRepository(StorageLocation::class)->findBy(['owner' => $owner]) as $location) {
            $known[mb_strtolower($location->getName())] = $location->getId();
        }
        foreach (array_unique($names) as $name) {
            if ('' === $name || isset($known[mb_strtolower($name)])) {
                continue;
            }
            if (\count($known) >= self::MAX_LOCATIONS) {
                throw new \InvalidArgumentException(\sprintf('Trop de rangements différents (%d au maximum).', self::MAX_LOCATIONS));
            }
            $location = new StorageLocation($owner, $name);
            $this->em->persist($location);
            $known[mb_strtolower($name)] = $location->getId();
        }
        $this->em->flush();

        return $known;
    }
}
