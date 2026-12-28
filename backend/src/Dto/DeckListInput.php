<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeckListInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 60000)]
        public string $text,
        public bool $replace = false,
    ) {
    }
}
