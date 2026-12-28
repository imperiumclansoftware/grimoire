<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Catalog\ScryfallCardMapper;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScryfallCardMapperTest extends TestCase
{
    /** « placeholder » = visuel anglais barré d'un bandeau : l'application doit alors montrer l'image anglaise. */
    #[TestWith(['placeholder', null])]
    #[TestWith(['missing', null])]
    #[TestWith(['lowres', 'https://cards.scryfall.io/grid/a.webp'])]
    #[TestWith(['highres_scan', 'https://cards.scryfall.io/grid/a.webp'])]
    public function testOnlyRealFrenchImagesAreKept(string $status, ?string $expected): void
    {
        $french = (new ScryfallCardMapper())->french([
            'id' => 'x', 'set' => 'm11', 'collector_number' => '1', 'printed_name' => 'Foudre',
            'image_status' => $status, 'image_uris' => ['grid' => 'https://cards.scryfall.io/grid/a.webp'],
        ]);

        self::assertSame(['Foudre', $expected], [$french['fr_name'], $french['fr_image']]);
    }
}
