<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Condition;
use App\Enum\Finish;
use App\Repository\CollectionItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Lot d'exemplaires identiques possédés. L'unicité du lot (impression, finition, langue, état, rangement)
 * est garantie par un index NULLS NOT DISTINCT créé dans la migration.
 */
#[ORM\Entity(repositoryClass: CollectionItemRepository::class)]
#[ORM\Table(name: 'collection_item')]
class CollectionItem
{
    public const int MAX_QUANTITY = 9999;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $owner,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private CardPrint $print,
        #[ORM\Column]
        private int $quantity = 1,
        #[ORM\Column(length: 10, enumType: Finish::class)]
        private Finish $finish = Finish::Nonfoil,
        #[ORM\Column(length: 5)]
        private string $lang = 'fr',
        #[ORM\Column(length: 2, enumType: Condition::class)]
        private Condition $condition = Condition::NearMint,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true)]
        private ?StorageLocation $location = null,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getPrint(): CardPrint
    {
        return $this->print;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getFinish(): Finish
    {
        return $this->finish;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    public function getCondition(): Condition
    {
        return $this->condition;
    }

    public function getLocation(): ?StorageLocation
    {
        return $this->location;
    }
}
