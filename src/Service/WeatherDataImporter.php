<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\City;
use App\Entity\Forecast;
use App\Entity\WeatherStation;
use App\Repository\CityRepository;
use App\Repository\ForecastRepository;
use App\Repository\WeatherStationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class WeatherDataImporter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CityRepository $cityRepository,
        private readonly WeatherStationRepository $stationRepository,
        private readonly ForecastRepository $forecastRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $weatherDataset
     */
    public function import(array $weatherDataset): int
    {
        if (!isset($weatherDataset['cities']) || !is_array($weatherDataset['cities'])) {
            throw new \InvalidArgumentException('Nieprawidłowy format JSON: brak tablicy "cities".');
        }

        return (int) $this->entityManager->wrapInTransaction(function () use ($weatherDataset): int {
            $importedForecasts = 0;

            foreach ($weatherDataset['cities'] as $cityData) {
                $city = $this->upsertCity($cityData);

                foreach ($cityData['stations'] ?? [] as $stationData) {
                    $station = $this->upsertStation($city, $stationData);

                    foreach ($stationData['forecasts'] ?? [] as $forecastData) {
                        $this->upsertForecast($station, $forecastData);
                        ++$importedForecasts;
                    }
                }
            }

            $this->entityManager->flush();

            return $importedForecasts;
        });
    }

    /** @param array<string, mixed> $data */
    private function upsertCity(array $data): City
    {
        $name = (string) ($data['name'] ?? '');
        $country = (string) ($data['country'] ?? 'Polska');

        $city = $this->cityRepository->findOneByNameAndCountry($name, $country);
        if ($city === null) {
            $city = (new City())
                ->setName($name)
                ->setCountry($country);
            $this->entityManager->persist($city);
        }

        $city
            ->setLatitude((float) ($data['latitude'] ?? 0.0))
            ->setLongitude((float) ($data['longitude'] ?? 0.0));

        return $city;
    }

    /** @param array<string, mixed> $data */
    private function upsertStation(City $city, array $data): WeatherStation
    {
        $code = (string) ($data['code'] ?? '');

        $station = $this->stationRepository->findOneByCode($code);
        if ($station === null) {
            $station = (new WeatherStation())->setCode($code);
            $this->entityManager->persist($station);
        }

        $station
            ->setCity($city)
            ->setName((string) ($data['name'] ?? $code))
            ->setActive((bool) ($data['active'] ?? true));

        return $station;
    }

    /** @param array<string, mixed> $data */
    private function upsertForecast(WeatherStation $station, array $data): Forecast
    {
        $rawTime = (string) ($data['forecast_time'] ?? $data['forecastTime'] ?? 'now');
        $time = new \DateTimeImmutable($rawTime);

        $forecast = $station->getId() !== null
            ? $this->forecastRepository->findOneByStationAndTime($station, $time)
            : null;

        if ($forecast === null) {
            $forecast = (new Forecast())
                ->setWeatherStation($station)
                ->setForecastTime($time);
            $this->entityManager->persist($forecast);
        }

        $forecast
            ->setTemperature((float) ($data['temperature_c'] ?? $data['temperature'] ?? 0.0))
            ->setWindSpeed((float) ($data['wind_speed_kmh'] ?? $data['windSpeed'] ?? 0.0))
            ->setHumidity((int) ($data['humidity'] ?? 0))
            ->setPressure((int) ($data['pressure_hpa'] ?? $data['pressure'] ?? 1013))
            ->setWeatherState((string) ($data['weather_code'] ?? $data['weatherState'] ?? 'sun'));

        return $forecast;
    }
}
