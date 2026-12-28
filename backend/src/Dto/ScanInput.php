<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ScanInput
{
    public function __construct(
        /** @var list<string> */
        #[Assert\Count(min: 1, max: 30)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Regex('/^[0-9a-f]{128}$/')])]
        public array $hashes,
    ) {
    }
}
