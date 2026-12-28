<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Impression d'une carte : (extension, numéro). Identifiant = id Scryfall de la version anglaise
 * (ou de la seule langue existante). La version française est une traduction portée par la même ligne :
 * Scryfall ne publie de prix que sur la version anglaise (voir docs/adr/0003).
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'card_print')]
#[ORM\Index(name: 'idx_print_set_number', columns: ['set_code', 'collector_number'])]
#[ORM\Index(name: 'idx_print_fr', columns: ['fr_id'])]
class CardPrint
{
    /** @param list<string> $finishes */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $id,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Card $card,
        #[ORM\Column(length: 10)]
        private string $setCode,
        #[ORM\Column(length: 100)]
        private string $setName,
        #[ORM\Column(length: 20)]
        private string $collectorNumber,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $releasedAt,
        #[ORM\Column(length: 10)]
        private string $rarity = 'common',
        #[ORM\Column(length: 5)]
        private string $lang = 'en',
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $finishes = ['nonfoil'],
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $image = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $imageBack = null,
        #[ORM\Column(type: UuidType::NAME, nullable: true)]
        private ?Uuid $frId = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $frName = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $frImage = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $frImageBack = null,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
        private ?string $priceEur = null,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
        private ?string $priceEurFoil = null,
        /** Promo, plein cadre, sans bordure, surdimensionnée… : jamais choisie comme impression par défaut si une normale existe. */
        #[ORM\Column]
        private bool $special = false,
    ) {
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCard(): Card
    {
        return $this->card;
    }

    public function getSetCode(): string
    {
        return $this->setCode;
    }

    public function getSetName(): string
    {
        return $this->setName;
    }

    public function getCollectorNumber(): string
    {
        return $this->collectorNumber;
    }

    public function getReleasedAt(): \DateTimeImmutable
    {
        return $this->releasedAt;
    }

    public function getRarity(): string
    {
        return $this->rarity;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    /** @return list<string> */
    public function getFinishes(): array
    {
        return $this->finishes;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function getImageBack(): ?string
    {
        return $this->imageBack;
    }

    public function getFrId(): ?Uuid
    {
        return $this->frId;
    }

    public function getFrName(): ?string
    {
        return $this->frName;
    }

    public function getFrImage(): ?string
    {
        return $this->frImage;
    }

    public function getFrImageBack(): ?string
    {
        return $this->frImageBack;
    }

    public function getPriceEur(): ?string
    {
        return $this->priceEur;
    }

    public function getPriceEurFoil(): ?string
    {
        return $this->priceEurFoil;
    }

    public function isSpecial(): bool
    {
        return $this->special;
    }
}
