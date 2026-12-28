<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CardSearchQuery
{
    public const int PAGE_SIZE = 60;

    public function __construct(
        #[Assert\Length(max: 150)]
        public string $q = '',
        #[Assert\Length(max: 150)]
        public string $text = '',
        #[Assert\Length(max: 60)]
        public string $type = '',
        /** Lettres WUBRG, ou « C » pour incolore. */
        #[Assert\Regex('/^(C|[WUBRG]{0,5})$/')]
        public string $colors = '',
        #[Assert\Range(min: 0, max: 20)]
        public ?int $cmc = null,
        #[Assert\Choice(choices: ['', 'common', 'uncommon', 'rare', 'mythic'])]
        public string $rarity = '',
        #[Assert\Regex('/^[a-z0-9]{0,10}$/')]
        public string $set = '',
        #[Assert\Choice(choices: ['', 'commander', 'duel', 'standard', 'pioneer', 'modern', 'legacy', 'vintage', 'pauper', 'premodern'])]
        public string $format = '',
        public bool $owned = false,
        public bool $extras = false,
        #[Assert\Choice(choices: ['relevance', 'name', 'cmc', 'price', 'newest'])]
        public string $sort = 'relevance',
        #[Assert\Range(min: 1, max: 500)]
        public int $page = 1,
    ) {
    }
}
