<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Board;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeckCardInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $cardId,
        /** 0 retire la carte. */
        #[Assert\Range(min: 0, max: 999)]
        public int $quantity,
        public Board $board = Board::Main,
        #[Assert\Uuid]
        public ?string $printId = null,
    ) {
    }
}
