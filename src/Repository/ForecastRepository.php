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

    public function findCityIdsWithForecasts(): array
    {
        $rows = $this->createQueryBuilder('f')
            ->select('DISTINCT c.id AS cityId')
            ->innerJoin('f.weatherStation', 's')
            ->innerJoin('s.city', 'c')
            ->andWhere('s.active = true')
            ->getQuery()
            ->getScalarResult();

        $ids = [];
        foreach ($rows as $row) {
            if (isset($row['cityId'])) {
                $ids[] = (int) $row['cityId'];
            }
        }

        return $ids;
    }

    public function countByCityMap(): array
    {
        $rows = $this->createQueryBuilder('f')
            ->select('c.id AS cityId, COUNT(f.id) AS forecastsCount')
            ->innerJoin('f.weatherStation', 's')
            ->innerJoin('s.city', 'c')
            ->groupBy('c.id')
            ->getQuery()
            ->getScalarResult();

        $map = [];
        foreach ($rows as $row) {
            if (isset($row['cityId'])) {
                $map[(int) $row['cityId']] = (int) $row['forecastsCount'];
            }
        }

        return $map;
    }
}
