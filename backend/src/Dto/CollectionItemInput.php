<?php

declare(strict_types=1);

namespace App\Dto;

use App\Collection\Lot;
use App\Entity\CollectionItem;
use App\Enum\Condition;
use App\Enum\Finish;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CollectionItemInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $printId,
        #[Assert\Range(min: 1, max: CollectionItem::MAX_QUANTITY)]
        public int $quantity = 1,
        public Finish $finish = Finish::Nonfoil,
        #[Assert\Choice(choices: Lot::LANGS)]
        public string $lang = 'fr',
        public Condition $condition = Condition::NearMint,
        #[Assert\Uuid]
        public ?string $locationId = null,
    ) {
    }

    public function toLot(): Lot
    {
        return new Lot(
            Uuid::fromString($this->printId), $this->quantity, $this->finish, $this->lang, $this->condition,
            null === $this->locationId ? null : Uuid::fromString($this->locationId),
        );
    }
}
