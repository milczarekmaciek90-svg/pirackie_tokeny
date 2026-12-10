<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Forecast;
use App\Entity\WeatherStation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Forecast>
 */
class ForecastRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Forecast::class);
    }

    /** @return list<Forecast> */
    public function findByCityIdWithStation(int $cityId): array
    {
        return $this->createQueryBuilder('f')
            ->innerJoin('f.weatherStation', 's')
            ->addSelect('s')
            ->innerJoin('s.city', 'c')
            ->addSelect('c')
            ->andWhere('c.id = :cityId')
            ->andWhere('s.active = true')
            ->setParameter('cityId', $cityId)
            ->orderBy('f.forecastTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByStationAndTime(WeatherStation $station, \DateTimeImmutable $time): ?Forecast
    {
        return $this->findOneBy([
            'weatherStation' => $station,
            'forecastTime' => $time,
        ]);
    }

    /** @return list<Forecast> */
    public function findForAdmin(?int $stationId = null, int $limit = 100): array
    {
        $qb = $this->createQueryBuilder('f')
            ->innerJoin('f.weatherStation', 's')
            ->addSelect('s')
            ->innerJoin('s.city', 'c')
            ->addSelect('c')
            ->orderBy('f.forecastTime', 'DESC');

        if ($stationId !== null) {
            $qb->andWhere('s.id = :stationId')
                ->setParameter('stationId', $stationId);
        } else {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }
}
