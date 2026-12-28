<?php

declare(strict_types=1);

namespace App\Catalog;

/** Fragment SQL commun aux imports de collection et de deck. */
final class CardNameLookup
{
    /**
     * Cartes portant un nom donné. Une union, et non un « OR » : chaque branche utilise son propre index.
     *
     * @param literal-string $source relation fournissant « line » et « name » (en minuscules)
     *
     * @return literal-string requête renvoyant line, card_id, name_rank (0 = nom anglais exact)
     */
    public static function sql(string $source): string
    {
        return "SELECT r.line, c.id AS card_id, 0 AS name_rank FROM $source r JOIN card c ON LOWER(c.name) = r.name WHERE NOT c.extra
            UNION ALL SELECT r.line, c.id, 1 FROM $source r JOIN card c ON LOWER(c.fr_name) = r.name WHERE NOT c.extra
            UNION ALL SELECT r.line, c.id, 2 FROM $source r JOIN card c ON LOWER(split_part(c.name, ' // ', 1)) = r.name WHERE NOT c.extra";
    }
}
