<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\DeckFormat;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeckInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
        public DeckFormat $format = DeckFormat::Casual,
        #[Assert\Length(max: 5000)]
        public string $description = '',
        public bool $shared = false,
    ) {
    }
}
