<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InventoryItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class InventoryItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InventoryItem::class);
    }

    public function findOneByUserAndItem(int $userId, int $itemId): ?InventoryItem
    {
        return $this->createQueryBuilder('i')
            ->andWhere('IDENTITY(i.user) = :userId')
            ->andWhere('IDENTITY(i.cosmeticItem) = :itemId')
            ->setParameter('userId', $userId)
            ->setParameter('itemId', $itemId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
