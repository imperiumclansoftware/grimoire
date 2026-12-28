<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Board;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'deck_card')]
#[ORM\Index(name: 'idx_deck_card_lookup', columns: ['deck_id', 'card_id', 'board'])]
class DeckCard
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'cards')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Deck $deck,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Card $card,
        #[ORM\Column(length: 10, enumType: Board::class)]
        private Board $board,
        #[ORM\Column]
        private int $quantity,
        /** Impression choisie ; à défaut, celle de la carte. */
        #[ORM\ManyToOne]
        private ?CardPrint $print = null,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDeck(): Deck
    {
        return $this->deck;
    }

    public function getCard(): Card
    {
        return $this->card;
    }

    public function getBoard(): Board
    {
        return $this->board;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getPrint(): ?CardPrint
    {
        return $this->print;
    }

    public function change(int $quantity, ?CardPrint $print): void
    {
        $this->quantity = $quantity;
        $this->print = $print;
    }
}
