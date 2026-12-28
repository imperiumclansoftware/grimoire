<?php

declare(strict_types=1);

namespace App\Catalog;

use Doctrine\DBAL\Connection;

/** Relevé quotidien des prix (impressions possédées seulement) et de la valeur de chaque collection. */
final readonly class PriceHistory
{
    /** Prix unitaire d'un lot : « foil » et « etched » utilisent le prix foil. NULL = prix inconnu, jamais remplacé par une estimation. */
    public const string UNIT_PRICE = "(CASE WHEN i.finish = 'nonfoil' THEN p.price_eur ELSE p.price_eur_foil END)";

    public function __construct(private Connection $db)
    {
    }

    public function snapshot(): void
    {
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO price_point (print_id, day, eur, eur_foil)
            SELECT p.id, CURRENT_DATE, p.price_eur, p.price_eur_foil FROM card_print p
            WHERE EXISTS (SELECT 1 FROM collection_item i WHERE i.print_id = p.id)
            ON CONFLICT (print_id, day) DO UPDATE SET eur = EXCLUDED.eur, eur_foil = EXCLUDED.eur_foil
            SQL);
        $this->db->executeStatement(\sprintf(<<<'SQL'
            INSERT INTO collection_value (owner_id, day, total_eur, card_count)
            SELECT i.owner_id, CURRENT_DATE, COALESCE(SUM(i.quantity * %s), 0), SUM(i.quantity)
            FROM collection_item i JOIN card_print p ON p.id = i.print_id GROUP BY i.owner_id
            ON CONFLICT (owner_id, day) DO UPDATE SET total_eur = EXCLUDED.total_eur, card_count = EXCLUDED.card_count
            SQL, self::UNIT_PRICE));
    }
}
