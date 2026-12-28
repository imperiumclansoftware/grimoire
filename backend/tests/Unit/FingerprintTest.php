<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Scan\Fingerprint;
use PHPUnit\Framework\TestCase;

final class FingerprintTest extends TestCase
{
    /** Même image et même valeur dans frontend/src/app/features/scan/fingerprint.spec.ts. */
    private const string REFERENCE = '936463c33c9c2e9907d16d6b4c198d59e237b80e8562b90e6a35cff15dc86d6ad3607c9726ba09dd4ebb4dfb3144b622d805d360d344da05b62231444fbb4ffb';

    public function testReferenceImage(): void
    {
        $image = imagecreatetruecolor(252, 352);
        for ($y = 0; $y < 11; ++$y) {
            for ($x = 0; $x < 9; ++$x) {
                $v = 20 + ($x * 37 + $y * 91 + $x * $y * 53) % 180;
                imagefilledrectangle($image, $x * 28, $y * 32, $x * 28 + 27, $y * 32 + 31, (int) imagecolorallocate($image, $v, $v, $v));
            }
        }
        ob_start();
        imagepng($image);
        $bits = Fingerprint::fromImage((string) ob_get_clean());
        self::assertNotNull($bits);

        $expected = implode('', array_map(static fn (string $digit): string => \sprintf('%04b', hexdec($digit)), str_split(self::REFERENCE)));
        // L'arrondi de GD varie un peu d'une version à l'autre.
        self::assertLessThanOrEqual(8, array_sum(array_map(static fn (string $a, string $b): int => $a === $b ? 0 : 1, str_split($bits), str_split($expected))));
    }
}
