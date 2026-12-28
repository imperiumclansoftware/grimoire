<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Scan\Fingerprint;
use PHPUnit\Framework\Attributes\DataProvider;

final class CatalogTest extends ApiTestCase
{
    #[DataProvider('searches')]
    public function testSearch(string $query, string $expected): void
    {
        $this->loginAs($this->user('alice'));
        self::assertSame($expected, self::at($this->call('GET', '/api/cards?'.$query), 'items.0.name'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function searches(): iterable
    {
        yield 'anglais' => ['q=lightning', 'Lightning Bolt'];
        yield 'français' => ['q=foudre', 'Lightning Bolt'];
        yield 'faute de frappe' => ['q=contresrt', 'Counterspell'];
        yield 'apostrophe ignorée' => ['q=praetors+voice', "Atraxa, Praetors' Voice"];
        yield 'deux lettres' => ['q=so', 'Sol Ring'];
        yield 'extension et rareté' => ['set=lea&rarity=rare', 'Black Lotus'];
        yield 'multicolore' => ['colors=WUBG', "Atraxa, Praetors' Voice"];
        yield 'texte de règle' => ['text=any+number+of+cards', 'Relentless Rats'];
        yield 'format' => ['format=vintage&q=lotus', 'Black Lotus'];
    }

    public function testInvalidFiltersAreRejected(): void
    {
        $this->loginAs($this->user('alice'));
        $this->call('GET', '/api/cards?page=0', [], 422);
        $this->call('GET', '/api/cards?sort=price;drop', [], 422);
        $this->call('GET', '/api/collection?location=abc', [], 422);
    }

    public function testLikeWildcardsAreLiteral(): void
    {
        $this->loginAs($this->user('alice'));
        self::assertSame(0, self::at($this->call('GET', '/api/cards?text=%25%25%25'), 'total'));
    }

    public function testDigitalCardsAreSkippedAndDoubleFacesKept(): void
    {
        self::assertSame(8, $this->db->fetchOne('SELECT COUNT(*) FROM card_print'));
        $this->loginAs($this->user('alice'));
        $card = $this->call('GET', '/api/cards/'.$this->cardId('Delver of Secrets // Insectile Aberration'));
        self::assertIsString(self::at($card, 'print.imageBack'));
        $text = self::at($card, 'text');
        self::assertIsString($text);
        self::assertStringContainsString('//', $text);
    }

    public function testScanMatchesNearestFingerprint(): void
    {
        $bolt = str_repeat('0110', 128);
        $ring = str_repeat('1001', 128);
        foreach (['Lightning Bolt' => $bolt, 'Sol Ring' => $ring] as $name => $hash) {
            $this->db->executeStatement('INSERT INTO card_fingerprint (print_id, image, hash) VALUES (?, ?, CAST(? AS bit(512)))', [$this->printId($name), 'x', $hash]);
        }
        $this->loginAs($this->user('alice'));
        $far = str_repeat('0', 128);
        $near = 'f'.str_repeat('6', 127); // 2 bits d'écart avec la Foudre

        $items = self::at($this->call('POST', '/api/scan/match', ['hashes' => [$far, $near]]), 'items');
        self::assertIsArray($items);
        self::assertCount(1, $items);
        self::assertSame(['Lightning Bolt', 2, true], [self::at($items, '0.name'), self::at($items, '0.distance'), self::at($items, '0.certain')]);

        self::assertSame([], self::at($this->call('POST', '/api/scan/match', ['hashes' => [$far]]), 'items'));

        // Zone grise (130 bits) : certaine tant qu'aucune autre carte n'est presque aussi proche.
        $flip = static fn (int $bits): string => strtr(substr($bolt, 0, $bits), '01', '10').substr($bolt, $bits);
        $hex = implode('', array_map(static fn (string $n): string => dechex((int) bindec($n)), str_split($flip(130), 4)));
        self::assertTrue(self::at($this->call('POST', '/api/scan/match', ['hashes' => [$hex]]), 'items.0.certain'));
        $this->db->executeStatement('UPDATE card_fingerprint SET hash = CAST(? AS bit(512)) WHERE print_id = ?', [$flip(265), $this->printId('Sol Ring')]);
        $tied = $this->call('POST', '/api/scan/match', ['hashes' => [$hex]]);
        self::assertSame([130, 135, false], [self::at($tied, 'items.0.distance'), self::at($tied, 'items.1.distance'), self::at($tied, 'items.0.certain')]);

        $this->call('POST', '/api/scan/match', ['hashes' => ['zz']], 422);
        $this->call('POST', '/api/scan/match', ['hashes' => []], 422);
    }

    public function testFingerprintIgnoresScaleAndBrightness(): void
    {
        // Mosaïque pseudo-aléatoire fixe : assez de détails pour que chaque bit ait un sens.
        $draw = static function (int $scale, int $light): string {
            $image = imagecreatetruecolor(max(1, 63 * $scale), max(1, 88 * $scale));
            for ($y = 0; $y < 11; ++$y) {
                for ($x = 0; $x < 9; ++$x) {
                    $v = max(0, min(255, 20 + crc32("$x,$y") % 180 + $light));
                    imagefilledrectangle($image, $x * 7 * $scale, $y * 8 * $scale, ($x + 1) * 7 * $scale - 1, ($y + 1) * 8 * $scale - 1, (int) imagecolorallocate($image, $v, $v, $v));
                }
            }
            ob_start();
            imagepng($image);

            return (string) ob_get_clean();
        };
        $a = Fingerprint::fromImage($draw(2, 0));
        $b = Fingerprint::fromImage($draw(6, 40));
        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertSame(Fingerprint::BITS, \strlen($a));
        self::assertLessThan(60, array_sum(array_map(static fn (string $x, string $y): int => $x === $y ? 0 : 1, str_split($a), str_split($b))));
        self::assertNull(Fingerprint::fromImage('pas une image'));
    }
}
