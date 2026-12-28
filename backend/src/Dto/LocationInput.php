<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\LocationKind;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class LocationInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 80)]
        public string $name,
        public LocationKind $kind = LocationKind::Binder,
    ) {
    }
}
