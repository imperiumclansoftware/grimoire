<?php

declare(strict_types=1);

namespace App\Catalog;

/** Forme de recherche commune aux données et aux requêtes : minuscules, sans accents ni ponctuation. */
final class TextNormalizer
{
    private static ?\Transliterator $transliterator = null;

    public static function normalize(string $text): string
    {
        self::$transliterator ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')
            ?? throw new \RuntimeException('Extension intl indisponible.');
        $ascii = self::$transliterator->transliterate($text);

        // L'apostrophe est supprimée (« Urza's » → « urzas »), le reste de la ponctuation devient un espace.
        $clean = preg_replace(["/['`’]/u", '/[^a-z0-9]+/'], ['', ' '], false === $ascii ? '' : $ascii);

        return trim($clean ?? '');
    }
}
