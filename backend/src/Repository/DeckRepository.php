<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Deck;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<Deck> */
class DeckRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Deck::class);
    }

    /** Charge les cartes et impressions en une requête (évite le N+1 de l'analyse). */
    public function hydrateCards(Deck $deck): void
    {
        $this->createQueryBuilder('d')
            ->leftJoin('d.cards', 'dc')->addSelect('dc')
            ->leftJoin('dc.card', 'c')->addSelect('c')
            ->leftJoin('dc.print', 'p')->addSelect('p')
            ->andWhere('d.id = :id')->setParameter('id', $deck->getId(), 'uuid')
            ->getQuery()->setHint(\Doctrine\ORM\Query::HINT_REFRESH, true)->getResult();
    }

    public function countForOwner(Uuid $ownerId): int
    {
        return $this->count(['owner' => $ownerId]);
    }
}
