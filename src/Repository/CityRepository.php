<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\City;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<City>
 */
class CityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, City::class);
    }

    /** @return list<City> */
    public function findByNamePrefix(string $query, int $limit = 10): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('LOWER(c.name) LIKE :prefix')
            ->setParameter('prefix', mb_strtolower(trim($query)).'%')
            ->orderBy('c.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findOneByNameAndCountry(string $name, string $country): ?City
    {
        return $this->findOneBy(['name' => $name, 'country' => $country]);
    }

    public function findAllWithStations(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.weatherStations', 's')
            ->addSelect('s')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
