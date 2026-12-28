<?php

declare(strict_types=1);

namespace App\Catalog;

use App\Support\Row;

/** Forme JSON commune d'une carte et d'une impression dans toute l'API. */
final class CardView
{
    /** Colonnes SQL attendues par summary() : alias « c » = card, « p » = card_print. */
    public const string COLUMNS = 'c.id AS card_id, c.name, COALESCE(p.fr_name, c.fr_name) AS fr_name, c.mana_cost, c.cmc, c.type_line, c.colors, c.color_identity,
        p.id AS print_id, p.set_code, p.set_name, p.collector_number, p.rarity, p.finishes, p.image, p.image_back, p.fr_image, p.fr_image_back,
        p.price_eur, p.price_eur_foil, p.released_at, p.lang AS print_lang';

    /** @return array<string, mixed> */
    public static function summary(Row $r): array
    {
        return [
            'id' => $r->str('card_id'),
            'name' => $r->str('name'),
            'frName' => $r->strOrNull('fr_name'),
            'manaCost' => $r->str('mana_cost'),
            'cmc' => $r->float('cmc'),
            'typeLine' => $r->str('type_line'),
            'colors' => $r->str('colors'),
            'colorIdentity' => $r->str('color_identity'),
            'print' => self::print($r),
        ];
    }

    /** @return array<string, mixed> */
    public static function print(Row $r): array
    {
        return [
            'id' => $r->str('print_id'),
            'setCode' => $r->str('set_code'),
            'setName' => $r->str('set_name'),
            'number' => $r->str('collector_number'),
            'rarity' => $r->str('rarity'),
            'lang' => $r->str('print_lang'),
            'releasedAt' => $r->str('released_at'),
            'finishes' => $r->json('finishes'),
            'image' => $r->strOrNull('image'),
            'imageBack' => $r->strOrNull('image_back'),
            'frImage' => $r->strOrNull('fr_image'),
            'frImageBack' => $r->strOrNull('fr_image_back'),
            'priceEur' => $r->floatOrNull('price_eur'),
            'priceEurFoil' => $r->floatOrNull('price_eur_foil'),
        ];
    }
}
