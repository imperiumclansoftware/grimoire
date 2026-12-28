<?php

declare(strict_types=1);

namespace App\Scan;

/**
 * Empreinte visuelle d'une carte : 512 bits = 256 pour la carte entière + 256 pour l'illustration.
 * Chaque moitié est une pHash : luminance moyenne sur 32 × 32 cases, DCT-II, 16 × 16 basses fréquences comparées à leur médiane.
 *
 * ATTENTION : même calcul que frontend/src/app/features/scan/fingerprint.ts. Toute modification se fait des deux côtés
 * et impose de vider card_fingerprint (voir docs/adr/0004).
 */
final class Fingerprint
{
    public const int BITS = 512;
    private const int N = 32;
    private const int K = 16;
    /** x, y, largeur, hauteur en fraction de la carte. */
    private const array REGIONS = [[0.03, 0.025, 0.94, 0.95], [0.08, 0.115, 0.84, 0.43]];

    /** @var list<list<float>>|null */
    private static ?array $cosines = null;

    /** @return string|null 512 caractères « 0 » / « 1 », null si l'image est illisible */
    public static function fromImage(string $binary): ?string
    {
        $image = @imagecreatefromstring($binary);
        if (false === $image) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $hash = '';
        foreach (self::REGIONS as [$x, $y, $w, $h]) {
            $small = imagecreatetruecolor(self::N, self::N);
            imagecopyresampled($small, $image, 0, 0, (int) round($x * $width), (int) round($y * $height), self::N, self::N, max(1, (int) round($w * $width)), max(1, (int) round($h * $height)));
            $luminance = [];
            for ($j = 0; $j < self::N; ++$j) {
                for ($i = 0; $i < self::N; ++$i) {
                    $c = (int) imagecolorat($small, $i, $j);
                    $luminance[] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
                }
            }
            $hash .= self::bits($luminance);
        }

        return $hash;
    }

    /** @param list<float> $luminance 32 × 32 valeurs, ligne par ligne */
    private static function bits(array $luminance): string
    {
        $cos = self::cosines();
        $rows = [];
        for ($y = 0; $y < self::N; ++$y) {
            for ($k = 0; $k < self::K; ++$k) {
                $sum = 0.0;
                for ($x = 0; $x < self::N; ++$x) {
                    $sum += $luminance[$y * self::N + $x] * $cos[$k][$x];
                }
                $rows[$y][$k] = $sum;
            }
        }
        $coefficients = [];
        for ($j = 0; $j < self::K; ++$j) {
            for ($k = 0; $k < self::K; ++$k) {
                $sum = 0.0;
                for ($y = 0; $y < self::N; ++$y) {
                    $sum += $rows[$y][$k] * $cos[$j][$y];
                }
                $coefficients[] = $sum;
            }
        }
        // Médiane sans le premier coefficient (luminosité moyenne, sans intérêt).
        $sorted = \array_slice($coefficients, 1);
        sort($sorted);
        $median = $sorted[127];

        return implode('', array_map(static fn (float $v): string => $v > $median ? '1' : '0', $coefficients));
    }

    /** @return list<list<float>> */
    private static function cosines(): array
    {
        if (null === self::$cosines) {
            $table = [];
            for ($k = 0; $k < self::K; ++$k) {
                $row = [];
                for ($n = 0; $n < self::N; ++$n) {
                    $row[] = cos(\M_PI * (2 * $n + 1) * $k / (2 * self::N));
                }
                $table[] = $row;
            }
            self::$cosines = $table;
        }

        return self::$cosines;
    }
}
