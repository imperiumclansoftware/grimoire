<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Board;
use App\Enum\DeckFormat;
use App\Repository\DeckRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: DeckRepository::class)]
#[ORM\Table(name: 'deck')]
class Deck
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, DeckCard> */
    #[ORM\OneToMany(targetEntity: DeckCard::class, mappedBy: 'deck', cascade: ['persist'], orphanRemoval: true)]
    private Collection $cards;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\Column(length: 120)]
        private string $name,
        #[ORM\Column(length: 20, enumType: DeckFormat::class)]
        private DeckFormat $format = DeckFormat::Casual,
        #[ORM\Column(type: 'text')]
        private string $description = '',
        /** Visible en lecture par les autres membres. */
        #[ORM\Column]
        private bool $shared = false,
    ) {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
        $this->cards = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getFormat(): DeckFormat
    {
        return $this->format;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function isShared(): bool
    {
        return $this->shared;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return list<DeckCard> */
    public function getCards(): array
    {
        return array_values($this->cards->toArray());
    }

    public function update(string $name, DeckFormat $format, string $description, bool $shared): void
    {
        $this->name = $name;
        $this->format = $format;
        $this->description = $description;
        $this->shared = $shared;
        $this->touch();
    }

    public function findCard(Card $card, Board $board): ?DeckCard
    {
        foreach ($this->cards as $entry) {
            if ($entry->getBoard() === $board && $entry->getCard()->getId()->equals($card->getId())) {
                return $entry;
            }
        }

        return null;
    }

    /** Fixe la quantité d'une carte dans une zone ; 0 la retire. */
    public function setCard(Card $card, Board $board, int $quantity, ?CardPrint $print = null): void
    {
        $entry = $this->findCard($card, $board);
        if ($quantity <= 0) {
            if (null !== $entry) {
                $this->cards->removeElement($entry);
            }
        } elseif (null === $entry) {
            $this->cards->add(new DeckCard($this, $card, $board, $quantity, $print));
        } else {
            $entry->change($quantity, $print ?? $entry->getPrint());
        }
        $this->touch();
    }

    public function clear(): void
    {
        $this->cards->clear();
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
