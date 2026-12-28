<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Carte au sens des règles (« oracle ») : un nom, un texte, des légalités. Identifiant = oracle_id de Scryfall.
 * Alimentée en SQL par CatalogImporter, jamais modifiée par les utilisateurs : lecture seule pour l'ORM.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'card')]
class Card
{
    /** @param array<string, string> $legalities */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $id,
        #[ORM\Column(length: 255)]
        private string $name,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $frName = null,
        /** Noms anglais et français normalisés (minuscules, sans accents), support de la recherche floue. */
        #[ORM\Column(type: 'text')]
        private string $searchText = '',
        #[ORM\Column(length: 100)]
        private string $manaCost = '',
        #[ORM\Column]
        private float $cmc = 0.0,
        #[ORM\Column(length: 255)]
        private string $typeLine = '',
        #[ORM\Column(type: 'text')]
        private string $oracleText = '',
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $frText = null,
        /** Sous-ensemble ordonné de « WUBRG ». */
        #[ORM\Column(length: 5)]
        private string $colors = '',
        #[ORM\Column(length: 5)]
        private string $colorIdentity = '',
        #[ORM\Column(type: 'json', options: ['jsonb' => true])]
        private array $legalities = [],
        #[ORM\Column(nullable: true)]
        private ?int $edhrecRank = null,
        /** Jetons, emblèmes, illustrations… : masqués par défaut dans la recherche. */
        #[ORM\Column]
        private bool $extra = false,
        /** Impression affichée par défaut (la plus récente disposant d'un prix). Sans clé étrangère : recalculée à chaque import. */
        #[ORM\Column(type: UuidType::NAME, nullable: true)]
        private ?Uuid $defaultPrintId = null,
    ) {
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getFrName(): ?string
    {
        return $this->frName;
    }

    public function getSearchText(): string
    {
        return $this->searchText;
    }

    public function getManaCost(): string
    {
        return $this->manaCost;
    }

    public function getCmc(): float
    {
        return $this->cmc;
    }

    public function getTypeLine(): string
    {
        return $this->typeLine;
    }

    public function getOracleText(): string
    {
        return $this->oracleText;
    }

    public function getFrText(): ?string
    {
        return $this->frText;
    }

    public function getColors(): string
    {
        return $this->colors;
    }

    public function getColorIdentity(): string
    {
        return $this->colorIdentity;
    }

    /** @return array<string, string> */
    public function getLegalities(): array
    {
        return $this->legalities;
    }

    public function getEdhrecRank(): ?int
    {
        return $this->edhrecRank;
    }

    public function isExtra(): bool
    {
        return $this->extra;
    }

    public function getDefaultPrintId(): ?Uuid
    {
        return $this->defaultPrintId;
    }
}
