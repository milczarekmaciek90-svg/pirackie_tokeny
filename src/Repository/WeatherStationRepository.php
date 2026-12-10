<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WeatherStation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WeatherStation>
 */
class WeatherStationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WeatherStation::class);
    }

    public function findOneByCode(string $code): ?WeatherStation
    {
        return $this->findOneBy(['code' => $code]);
    }

    /** @return list<WeatherStation> */
    public function findAllWithCity(): array
    {
        return $this->createQueryBuilder('s')
            ->innerJoin('s.city', 'c')
            ->addSelect('c')
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
