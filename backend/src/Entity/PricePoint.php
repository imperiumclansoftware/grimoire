<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Prix d'un jour, historisé uniquement pour les impressions possédées par au moins un membre. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'price_point')]
class PricePoint
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UuidType::NAME)]
        public readonly Uuid $printId,
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public readonly \DateTimeImmutable $day,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
        public readonly ?string $eur,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
        public readonly ?string $eurFoil,
    ) {
    }
}
