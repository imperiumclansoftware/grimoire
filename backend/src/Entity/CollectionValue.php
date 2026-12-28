<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Valeur totale de la collection d'un membre, relevée une fois par jour. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'collection_value')]
class CollectionValue
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UuidType::NAME)]
        public readonly Uuid $ownerId,
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public readonly \DateTimeImmutable $day,
        #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
        public readonly string $totalEur,
        #[ORM\Column]
        public readonly int $cardCount,
    ) {
    }
}
