<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Traduit un objet « card » de Scryfall en lignes SQL. Fonctions pures, sans accès réseau ni base.
 *
 * @phpstan-type Row array<string, scalar|array<mixed>|null>
 */
final class ScryfallCardMapper
{
    private const array EXTRA_LAYOUTS = ['token', 'double_faced_token', 'emblem', 'art_series', 'planar', 'scheme', 'vanguard', 'front_card'];
    private const string COLOR_ORDER = 'WUBRG';

    /** @param array<mixed> $c */
    public function isPhysical(array $c): bool
    {
        return true !== ($c['digital'] ?? false) && null !== $this->oracleId($c);
    }

    /** @param array<mixed> $c */
    public function oracleId(array $c): ?string
    {
        // Les cartes « reversible » ne portent l'oracle_id que sur leurs faces.
        return $this->str($c, 'oracle_id') ?? $this->str($this->faces($c)[0] ?? [], 'oracle_id');
    }

    /**
     * @param array<mixed> $c
     *
     * @return Row
     */
    public function card(array $c): array
    {
        $name = $this->cardName($c);

        return [
            'id' => $this->oracleId($c),
            'name' => $name,
            'search_text' => TextNormalizer::normalize($name),
            'mana_cost' => $this->joined($c, 'mana_cost', ' // '),
            'cmc' => is_numeric($c['cmc'] ?? null) ? (float) $c['cmc'] : 0.0,
            'type_line' => $this->joined($c, 'type_line', ' // '),
            'oracle_text' => $this->joined($c, 'oracle_text', "\n//\n"),
            'colors' => $this->colors($c, 'colors'),
            'color_identity' => $this->colors($c, 'color_identity'),
            'legalities' => \is_array($c['legalities'] ?? null) ? $c['legalities'] : [],
            'edhrec_rank' => \is_int($c['edhrec_rank'] ?? null) ? $c['edhrec_rank'] : null,
            'extra' => \in_array($this->str($c, 'layout'), self::EXTRA_LAYOUTS, true),
        ];
    }

    /**
     * @param array<mixed> $c
     *
     * @return Row
     */
    public function print(array $c): array
    {
        $prices = \is_array($c['prices'] ?? null) ? $c['prices'] : [];

        return [
            'id' => $this->str($c, 'id'),
            'card_id' => $this->oracleId($c),
            'set_code' => $this->str($c, 'set') ?? '',
            'set_name' => $this->str($c, 'set_name') ?? '',
            'collector_number' => $this->str($c, 'collector_number') ?? '',
            'released_at' => $this->str($c, 'released_at') ?? '1993-08-05',
            'rarity' => $this->str($c, 'rarity') ?? 'common',
            'lang' => $this->str($c, 'lang') ?? 'en',
            'finishes' => \is_array($c['finishes'] ?? null) ? array_values($c['finishes']) : ['nonfoil'],
            'image' => $this->image($c, 0),
            'image_back' => $this->image($c, 1),
            'price_eur' => $this->str($prices, 'eur'),
            'price_eur_foil' => $this->str($prices, 'eur_foil'),
            'special' => $this->isSpecial($c),
        ];
    }

    /**
     * @param array<mixed> $c
     *
     * @return array{fr_id: ?string, set_code: string, collector_number: string, fr_name: ?string, fr_image: ?string, fr_image_back: ?string}
     */
    public function french(array $c): array
    {
        return [
            'fr_id' => $this->str($c, 'id'),
            'set_code' => $this->str($c, 'set') ?? '',
            'collector_number' => $this->str($c, 'collector_number') ?? '',
            'fr_name' => $this->frenchName($c),
            'fr_image' => $this->image($c, 0),
            'fr_image_back' => $this->image($c, 1),
        ];
    }

    /** @param array<mixed> $c */
    public function frenchName(array $c): ?string
    {
        if (null !== $name = $this->str($c, 'printed_name')) {
            return $name;
        }
        $names = [];
        $translated = false;
        foreach ($this->faces($c) as $face) {
            $printed = $this->str($face, 'printed_name');
            $translated = $translated || null !== $printed;
            $names[] = $printed ?? $this->str($face, 'name') ?? '';
        }

        return $translated ? implode(' // ', array_unique($names)) : null;
    }

    /** @param array<mixed> $c */
    public function frenchText(array $c): ?string
    {
        $text = $this->joined($c, 'printed_text', "\n//\n");

        return '' === $text ? null : $text;
    }

    /** @param array<mixed> $c */
    private function cardName(array $c): string
    {
        $name = $this->str($c, 'name') ?? '';
        $parts = explode(' // ', $name);

        // « Forest // Forest » (cartes réversibles) : un seul nom.
        return 2 === \count($parts) && $parts[0] === $parts[1] ? $parts[0] : $name;
    }

    /**
     * Les cartes à une seule image mais plusieurs faces (aventure, split) portent image_uris à la racine.
     *
     * @param array<mixed> $c
     */
    private function image(array $c, int $face): ?string
    {
        // « placeholder » : visuel anglais barré de « Localized Image Not Available ».
        if (\in_array($this->str($c, 'image_status'), ['missing', 'placeholder'], true)) {
            return null;
        }
        $uris = $c['image_uris'] ?? null;
        if (\is_array($uris)) {
            return 0 === $face ? $this->str($uris, 'grid') : null;
        }
        $uris = $this->faces($c)[$face]['image_uris'] ?? null;

        return \is_array($uris) ? $this->str($uris, 'grid') : null;
    }

    /** @param array<mixed> $c */
    private function isSpecial(array $c): bool
    {
        return true === ($c['promo'] ?? false)
            || true === ($c['full_art'] ?? false)
            || true === ($c['oversized'] ?? false)
            || true === ($c['textless'] ?? false)
            || 'borderless' === ($c['border_color'] ?? null)
            || 'gold' === ($c['border_color'] ?? null)
            || \is_array($c['frame_effects'] ?? null) && array_any($c['frame_effects'], static fn (mixed $e): bool => \in_array($e, ['showcase', 'extendedart', 'inverted', 'etched'], true))
            || \in_array($c['set_type'] ?? null, ['promo', 'memorabilia', 'box', 'masterpiece'], true)
            || \in_array($c['set'] ?? null, ['sld', 'plst', 'mb1', 'mb2', 'fmb1', 'cmb1', 'cmb2', 'sum', 'ced', 'cei'], true);
    }

    /** @param array<mixed> $c */
    private function colors(array $c, string $key): string
    {
        $found = \is_array($c[$key] ?? null) ? $c[$key] : [];
        foreach (isset($c[$key]) ? [] : $this->faces($c) as $face) {
            $found = [...$found, ...(\is_array($face[$key] ?? null) ? $face[$key] : [])];
        }

        return implode('', array_filter(str_split(self::COLOR_ORDER), static fn (string $s): bool => \in_array($s, $found, true)));
    }

    /** @param array<mixed> $c */
    private function joined(array $c, string $key, string $glue): string
    {
        if (null !== $value = $this->str($c, $key)) {
            return $value;
        }
        $parts = array_map(fn (array $face): string => $this->str($face, $key) ?? '', $this->faces($c));

        return implode($glue, array_unique(array_filter($parts, static fn (string $p): bool => '' !== $p)));
    }

    /**
     * @param array<mixed> $c
     *
     * @return list<array<mixed>>
     */
    private function faces(array $c): array
    {
        return array_values(array_filter(\is_array($c['card_faces'] ?? null) ? $c['card_faces'] : [], \is_array(...)));
    }

    /** @param array<mixed> $c */
    private function str(array $c, string $key): ?string
    {
        $value = $c[$key] ?? null;

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
