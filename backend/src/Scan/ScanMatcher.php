<?php

declare(strict_types=1);

namespace App\Scan;

use App\Catalog\CardView;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Identifie une carte par distance de Hamming entre empreintes. L'image reste sur l'appareil : il n'envoie que des
 * empreintes, une par cadrage essayé (la carte n'est jamais parfaitement alignée sur le guide).
 */
final readonly class ScanMatcher
{
    /** Sous ce nombre de bits différents (sur 512), la carte est considérée comme reconnue. Mesures : docs/adr/0004. */
    public const int CERTAIN = 120;
    /** Jusqu'ici, elle l'est seulement si la carte suivante est nettement plus loin : le hasard, lui, donne des ex æquo. */
    public const int LIKELY = 140;
    private const int LEAD = 14;
    /** Au-delà, la ressemblance n'est plus distinguable du hasard. */
    public const int PLAUSIBLE = 175;
    private const int SHORTLIST = 300;
    private const int LIMIT = 6;

    public function __construct(private Connection $db)
    {
    }

    /**
     * @param non-empty-list<string> $hashes 128 chiffres hexadécimaux, cadrages centrés en premier
     *
     * @return list<array<string, mixed>> une entrée par carte, de la plus proche à la plus lointaine
     */
    public function match(array $hashes, Uuid $userId): array
    {
        $params = ['user' => (string) $userId];
        $distances = [];
        foreach ($hashes as $i => $hash) {
            $params["h$i"] = implode('', array_map(static fn (string $digit): string => \sprintf('%04b', hexdec($digit)), str_split($hash)));
            $distances[] = "bit_count(f.hash # CAST(:h$i AS bit(512)))";
        }
        // Tri grossier sur 3 cadrages pour tout le catalogue, puis tous les cadrages sur les 300 meilleurs.
        $coarse = 'LEAST('.implode(', ', \array_slice($distances, 0, 3)).')';
        $fine = 'LEAST('.implode(', ', $distances).')';
        $rows = $this->db->fetchAllAssociative(
            "WITH shortlist AS MATERIALIZED (
                SELECT f.print_id, f.hash FROM card_fingerprint f ORDER BY $coarse LIMIT ".self::SHORTLIST."
             ), ranked AS MATERIALIZED (
                SELECT f.print_id, p.card_id, $fine AS distance FROM shortlist f JOIN card_print p ON p.id = f.print_id
             ), best AS (
                SELECT DISTINCT ON (card_id) card_id, print_id, distance FROM ranked WHERE distance <= ".self::PLAUSIBLE.' ORDER BY card_id, distance
             )
             SELECT b.distance, '.CardView::COLUMNS.',
                (SELECT COALESCE(SUM(i.quantity), 0) FROM collection_item i JOIN card_print ip ON ip.id = i.print_id WHERE i.owner_id = :user AND ip.card_id = c.id) AS owned
             FROM best b JOIN card c ON c.id = b.card_id JOIN card_print p ON p.id = b.print_id ORDER BY b.distance, c.extra LIMIT '.self::LIMIT,
            $params,
        );

        $found = Row::all($rows);
        $lead = \count($found) > 1 ? $found[1]->int('distance') - $found[0]->int('distance') : Fingerprint::BITS;

        return array_map(static fn (Row $r): array => [
            ...CardView::summary($r),
            'owned' => $r->int('owned'),
            'distance' => $r->int('distance'),
            'certain' => $r->int('distance') <= self::CERTAIN || ($r === $found[0] && $r->int('distance') <= self::LIKELY && $lead >= self::LEAD),
        ], $found);
    }
}
