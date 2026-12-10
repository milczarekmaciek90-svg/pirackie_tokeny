<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InventoryItem;
use App\Entity\User;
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

    public function findByUserWithCosmetics(User $user): array
    {
        return $this->createQueryBuilder('i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->addSelect('c')
            ->andWhere('i.user = :user')
            ->andWhere('i.quantity > 0')
            ->setParameter('user', $user)
            ->orderBy('i.isActive', 'DESC')
            ->addOrderBy('c.type', 'ASC')
            ->addOrderBy('i.acquiredAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveByUser(User $user): array
    {
        return $this->createQueryBuilder('i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->addSelect('c')
            ->andWhere('i.user = :user')
            ->andWhere('i.isActive = true')
            ->andWhere('i.quantity > 0')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    public function findActiveByUserAndType(int $userId, string $type): array
    {
        return $this->createQueryBuilder('i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->addSelect('c')
            ->andWhere('IDENTITY(i.user) = :userId')
            ->andWhere('i.isActive = true')
            ->andWhere('c.type = :type')
            ->setParameter('userId', $userId)
            ->setParameter('type', $type)
            ->getQuery()
            ->getResult();
    }

    public function findOneByUserAndItemWithCosmetic(int $userId, int $itemId): ?InventoryItem
    {
        return $this->createQueryBuilder('i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->addSelect('c')
            ->andWhere('IDENTITY(i.user) = :userId')
            ->andWhere('IDENTITY(i.cosmeticItem) = :itemId')
            ->setParameter('userId', $userId)
            ->setParameter('itemId', $itemId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
