<?php

declare(strict_types=1);

namespace App\Collection;

use App\Entity\CollectionItem;
use App\Enum\Condition;
use App\Enum\Finish;

/**
 * Lecture tolérante des exports CSV courants (Grimoire, ManaBox, Moxfield, Archidekt, Deckbox, Dragon Shield…)
 * et protection des cellules exportées.
 */
final class CsvFormat
{
    public const array HEADER = ['Quantity', 'Name', 'Set code', 'Set name', 'Collector number', 'Foil', 'Language', 'Condition', 'Rarity', 'Location', 'Price EUR', 'Scryfall ID'];

    private const array ALIASES = [
        'quantity' => ['quantity', 'count', 'qty', 'amount', 'quantite', 'quantité'],
        'name' => ['name', 'card name', 'card', 'nom'],
        'set' => ['set code', 'edition code', 'set', 'edition', 'expansion', 'set name'],
        'number' => ['collector number', 'card number', 'number', 'numero', 'numéro'],
        'scryfall' => ['scryfall id', 'scryfall_id', 'scryfallid'],
        'finish' => ['foil', 'finish', 'printing'],
        'lang' => ['language', 'lang', 'langue'],
        'condition' => ['condition', 'etat', 'état'],
        'location' => ['location', 'binder name', 'folder name', 'rangement'],
    ];

    private const array CONDITIONS = [
        'mt' => 'MT', 'm' => 'MT', 'mint' => 'MT',
        'nm' => 'NM', 'nearmint' => 'NM', 'nearmintmint' => 'NM',
        'ex' => 'EX', 'excellent' => 'EX', 'lightlyplayed' => 'EX', 'goodlightlyplayed' => 'EX', 'sp' => 'EX',
        'gd' => 'GD', 'good' => 'GD', 'moderatelyplayed' => 'GD', 'mp' => 'GD',
        'lp' => 'LP', 'lightplayed' => 'LP',
        'pl' => 'PL', 'played' => 'PL', 'heavilyplayed' => 'PL', 'hp' => 'PL',
        'po' => 'PO', 'poor' => 'PO', 'damaged' => 'PO', 'dmg' => 'PO', 'd' => 'PO',
    ];

    private const array LANGS = [
        'english' => 'en', 'anglais' => 'en', 'french' => 'fr', 'francais' => 'fr', 'français' => 'fr', 'german' => 'de', 'spanish' => 'es', 'italian' => 'it',
        'portuguese' => 'pt', 'japanese' => 'ja', 'jp' => 'ja', 'korean' => 'ko', 'kr' => 'ko', 'russian' => 'ru',
        'chinese' => 'zhs', 'simplified chinese' => 'zhs', 'chinese simplified' => 'zhs', 'traditional chinese' => 'zht', 'chinese traditional' => 'zht',
    ];

    /**
     * @return list<array{line: int, name: string, set: string, number: string, scryfall: string, quantity: int, finish: Finish, lang: ?string, condition: Condition, location: string}>
     *
     * @throws \InvalidArgumentException si le fichier n'est pas exploitable (message destiné à l'utilisateur)
     */
    public function parse(string $content, int $maxRows): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? '';
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        // Excel et Dragon Shield annoncent parfois le séparateur sur la première ligne.
        $offset = 0;
        if (1 === preg_match('/^"?sep=.{1,2}\r?\n/', $content, $m)) {
            $content = substr($content, \strlen($m[0]));
            $offset = 1;
        }
        $first = strtok($content, "\r\n");
        if (false === $first) {
            throw new \InvalidArgumentException('Le fichier est vide.');
        }
        $separator = array_reduce([',', ';', "\t"], static fn (string $best, string $s): string => substr_count($first, $s) > substr_count($first, $best) ? $s : $best, ',');

        $stream = fopen('php://temp', 'r+');
        \assert(false !== $stream);
        fwrite($stream, $content);
        rewind($stream);
        $columns = $this->columns(fgetcsv($stream, null, $separator, '"', '') ?: []);
        if (!isset($columns['name']) && !isset($columns['scryfall']) && !isset($columns['set'], $columns['number'])) {
            throw new \InvalidArgumentException('Colonnes non reconnues : il faut au moins « Name », « Scryfall ID », ou « Set code » et « Collector number ».');
        }

        $rows = [];
        $line = 1 + $offset;
        while (false !== $cells = fgetcsv($stream, null, $separator, '"', '')) {
            ++$line;
            $get = static fn (string $key): string => isset($columns[$key]) ? self::unescape(trim($cells[$columns[$key]] ?? '')) : '';
            if ('' === $get('name').$get('scryfall').$get('number')) {
                continue;
            }
            if (\count($rows) >= $maxRows) {
                throw new \InvalidArgumentException(\sprintf('Fichier trop long : %d lignes au maximum.', $maxRows));
            }
            $quantity = isset($columns['quantity']) ? (int) $get('quantity') : 1;
            if ($quantity < 1) {
                continue;
            }
            $rows[] = [
                'line' => $line,
                'name' => mb_substr($get('name'), 0, 255),
                'set' => mb_strtolower(mb_substr($get('set'), 0, 100)),
                'number' => mb_substr($get('number'), 0, 20),
                'scryfall' => strtolower($get('scryfall')),
                'quantity' => min($quantity, CollectionItem::MAX_QUANTITY),
                'finish' => $this->finish($get('finish')),
                'lang' => $this->lang($get('lang')),
                'condition' => $this->condition($get('condition')),
                'location' => mb_substr($get('location'), 0, 80),
            ];
        }
        fclose($stream);

        return $rows;
    }

    /** Neutralise les formules de tableur (« =… », « @… ») dans les textes exportés. */
    public static function escape(string $cell): string
    {
        return 1 === preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }

    private static function unescape(string $cell): string
    {
        return 1 === preg_match("/^'[=+\-@]/", $cell) ? substr($cell, 1) : $cell;
    }

    /**
     * @param array<int, string|null> $header
     *
     * @return array<string, int>
     */
    private function columns(array $header): array
    {
        $titles = array_map(static fn (?string $h): string => mb_strtolower(trim($h ?? '')), $header);
        $columns = [];
        foreach (self::ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                $index = array_search($alias, $titles, true);
                if (\is_int($index)) {
                    $columns[$key] = $index;
                    break;
                }
            }
        }

        return $columns;
    }

    private function finish(string $value): Finish
    {
        return match (mb_strtolower($value)) {
            'foil', 'true', '1', 'yes', 'oui' => Finish::Foil,
            'etched', 'foil etched', 'etched foil' => Finish::Etched,
            default => Finish::Nonfoil,
        };
    }

    private function lang(string $value): ?string
    {
        $value = mb_strtolower($value);

        return \in_array($value, Lot::LANGS, true) ? $value : self::LANGS[$value] ?? null;
    }

    private function condition(string $value): Condition
    {
        return Condition::from(self::CONDITIONS[preg_replace('/[^a-z]/', '', strtolower($value)) ?? ''] ?? 'NM');
    }
}
