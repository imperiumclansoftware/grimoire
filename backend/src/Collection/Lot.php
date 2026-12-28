<?php

declare(strict_types=1);

namespace App\Collection;

use App\Enum\Condition;
use App\Enum\Finish;
use Symfony\Component\Uid\Uuid;

/** Caractéristiques qui distinguent deux lots d'une même impression. */
final readonly class Lot
{
    public const array LANGS = ['en', 'fr', 'de', 'es', 'it', 'pt', 'ja', 'ko', 'ru', 'zhs', 'zht'];

    public function __construct(
        public Uuid $printId,
        public int $quantity,
        public Finish $finish = Finish::Nonfoil,
        public string $lang = 'fr',
        public Condition $condition = Condition::NearMint,
        public ?Uuid $locationId = null,
    ) {
    }
}
