<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Dernière version importée de chaque fichier Scryfall. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'catalog_sync')]
class CatalogSync
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 30)]
        public readonly string $source,
        #[ORM\Column(length: 40)]
        public readonly string $version,
        #[ORM\Column]
        public readonly \DateTimeImmutable $finishedAt,
        #[ORM\Column]
        public readonly int $rowCount,
    ) {
    }
}
