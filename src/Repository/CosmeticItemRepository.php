<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CosmeticItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class CosmeticItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CosmeticItem::class);
    }

    public function findAvailableForLottery(): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.dropWeight > 0')
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
