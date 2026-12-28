<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CollectionQuery
{
    public const int PAGE_SIZE = 60;

    public function __construct(
        #[Assert\Length(max: 150)]
        public string $q = '',
        #[Assert\Regex('/^(C|[WUBRG]{0,5})$/')]
        public string $colors = '',
        #[Assert\Choice(choices: ['', 'common', 'uncommon', 'rare', 'mythic'])]
        public string $rarity = '',
        #[Assert\Regex('/^[a-z0-9]{0,10}$/')]
        public string $set = '',
        #[Assert\Choice(choices: ['', 'nonfoil', 'foil', 'etched'])]
        public string $finish = '',
        /** Identifiant de rangement, ou « none » pour les cartes non rangées. */
        #[Assert\Regex('/^(|none|[0-9a-f-]{36})$/')]
        public string $location = '',
        #[Assert\Choice(choices: ['name', 'price', 'recent', 'set', 'quantity'])]
        public string $sort = 'name',
        #[Assert\Range(min: 1, max: 5000)]
        public int $page = 1,
    ) {
    }
}
