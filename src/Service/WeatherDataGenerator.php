<?php

declare(strict_types=1);

namespace App\Service;

final class WeatherDataGenerator
{
    public const INTERVAL_HOURS = 3;

    public const WEATHER_CODES = [
        'sun',
        'partly_cloudy',
        'clouds',
        'rain',
        'storm',
        'snow',
        'fog',
    ];

    private const DEFAULT_CITIES = [
        'Warszawa' => [
            'name' => 'Warszawa',
            'country' => 'Polska',
            'latitude' => 52.2297,
            'longitude' => 21.0122,
            'base_temp_c' => 2.5,
            'climate_profile' => 'continental',
            'stations' => [
                ['code' => 'PL-WAW-01', 'name' => 'Warszawa-Okęcie', 'active' => true],
                ['code' => 'PL-WAW-02', 'name' => 'Warszawa-Bielany', 'active' => true],
            ],
        ],
        'Kraków' => [
            'name' => 'Kraków',
            'country' => 'Polska',
            'latitude' => 50.0647,
            'longitude' => 19.9450,
            'base_temp_c' => 2.0,
            'climate_profile' => 'basin',
            'stations' => [
                ['code' => 'PL-KRK-01', 'name' => 'Kraków-Balice', 'active' => true],
                ['code' => 'PL-KRK-02', 'name' => 'Kraków-Nowa Huta (serwisowa)', 'active' => false],
            ],
        ],
        'Gdańsk' => [
            'name' => 'Gdańsk',
            'country' => 'Polska',
            'latitude' => 54.3520,
            'longitude' => 18.6466,
            'base_temp_c' => 3.5,
            'climate_profile' => 'maritime',
            'stations' => [
                ['code' => 'PL-GDN-01', 'name' => 'Gdańsk-Port Północny', 'active' => true],
            ],
        ],
        'Wrocław' => [
            'name' => 'Wrocław',
            'country' => 'Polska',
            'latitude' => 51.1079,
            'longitude' => 17.0385,
            'base_temp_c' => 3.8,
            'climate_profile' => 'mild',
            'stations' => [
                ['code' => 'PL-WRO-01', 'name' => 'Wrocław-Strachowice', 'active' => true],
            ],
        ],
        'Poznań' => [
            'name' => 'Poznań',
            'country' => 'Polska',
            'latitude' => 52.4064,
            'longitude' => 16.9252,
            'base_temp_c' => 3.0,
            'climate_profile' => 'continental',
            'stations' => [
                ['code' => 'PL-POZ-01', 'name' => 'Poznań-Ławica', 'active' => true],
            ],
        ],
        'Zakopane' => [
            'name' => 'Zakopane',
            'country' => 'Polska',
            'latitude' => 49.2992,
            'longitude' => 19.9496,
            'base_temp_c' => -3.0,
            'climate_profile' => 'mountain',
            'stations' => [
                ['code' => 'PL-ZAK-01', 'name' => 'Zakopane-Równia Krupowa', 'active' => true],
            ],
        ],
        'Londyn' => [
            'name' => 'Londyn',
            'country' => 'Wielka Brytania',
            'latitude' => 51.5072,
            'longitude' => -0.1276,
            'base_temp_c' => 7.2,
            'climate_profile' => 'maritime',
            'stations' => [
                ['code' => 'GB-LON-01', 'name' => 'London-Heathrow', 'active' => true],
            ],
        ],
        'Kijów' => [
            'name' => 'Kijów',
            'country' => 'Ukraina',
            'latitude' => 50.4501,
            'longitude' => 30.5234,
            'base_temp_c' => 0.5,
            'climate_profile' => 'continental',
            'stations' => [
                ['code' => 'UA-IEV-01', 'name' => 'Kyiv-Boryspil', 'active' => true],
            ],
        ],
    ];

    public function generateForCity(string $cityName, int $days = 7, ?\DateTimeImmutable $startDate = null): array
    {
        $trimmedName = trim($cityName);
        if ($trimmedName === '') {
            throw new \InvalidArgumentException('Nazwa miejscowości nie może być pusta.');
        }

        if ($days < 1 || $days > 30) {
            throw new \InvalidArgumentException('Liczba dni prognozy musi mieścić się w przedziale od 1 do 30.');
        }

        $cityConfig = $this->resolveCityConfig($trimmedName);
        $baseDate = ($startDate ?? new \DateTimeImmutable('today'))->setTime(0, 0);

        $stations = [];
        foreach ($cityConfig['stations'] as $stationIndex => $station) {
            $forecasts = $station['active']
                ? $this->buildStationForecasts(
                    $cityConfig['name'],
                    $station['code'],
                    $cityConfig['base_temp_c'],
                    $cityConfig['climate_profile'],
                    $stationIndex,
                    $days,
                    $baseDate,
                )
                : [];

            $stations[] = [
                'code' => $station['code'],
                'name' => $station['name'],
                'active' => $station['active'],
                'forecasts' => $forecasts,
            ];
        }

        return [
            'name' => $cityConfig['name'],
            'country' => $cityConfig['country'],
            'latitude' => $cityConfig['latitude'],
            'longitude' => $cityConfig['longitude'],
            'stations' => $stations,
        ];
    }

    public function generateDataset(int $days = 7, ?\DateTimeImmutable $startDate = null): array
    {
        $baseDate = ($startDate ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $cities = [];

        foreach (array_keys(self::DEFAULT_CITIES) as $cityName) {
            $cities[] = $this->generateForCity($cityName, $days, $baseDate);
        }

        return [
            'metadata' => [
                'generated_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'start_date' => $baseDate->format('Y-m-d'),
                'days' => $days,
                'interval_hours' => self::INTERVAL_HOURS,
                'units' => [
                    'temperature_c' => '°C',
                    'wind_speed_kmh' => 'km/h',
                    'humidity' => '%',
                    'pressure_hpa' => 'hPa',
                ],
                'weather_codes' => self::WEATHER_CODES,
                'disclaimer' => 'Prezentowane prognozy mają charakter demonstracyjny; w przypadku zagrożeń pogodowych należy korzystać z oficjalnych komunikatów służb.',
            ],
            'cities' => $cities,
        ];
    }

    private function resolveCityConfig(string $cityName): array
    {
        foreach (self::DEFAULT_CITIES as $knownName => $config) {
            if (mb_strtolower($knownName) === mb_strtolower($cityName)) {
                return $config;
            }
        }

        $seed = abs(crc32(mb_strtolower($cityName)));
        $codePrefix = strtoupper(substr((string) preg_replace('/[^a-zA-Z]/', '', $cityName), 0, 3) ?: 'CTY');

        return [
            'name' => $cityName,
            'country' => 'Polska',
            'latitude' => round(49.5 + (($seed % 500) / 100.0), 4),
            'longitude' => round(15.0 + (($seed % 800) / 100.0), 4),
            'base_temp_c' => round(1.5 + (($seed % 60) / 10.0), 1),
            'climate_profile' => 'continental',
            'stations' => [
                [
                    'code' => sprintf('PL-%s-01', $codePrefix),
                    'name' => sprintf('%s-Centrum', $cityName),
                    'active' => true,
                ],
            ],
        ];
    }

    private function buildStationForecasts(
        string $cityName,
        string $stationCode,
        float $baseTempC,
        string $climateProfile,
        int $stationIndex,
        int $days,
        \DateTimeImmutable $baseDate,
    ): array {
        $seed = abs(crc32($cityName . '|' . $stationCode . '|' . $baseDate->format('Y-m-d')));
        $rng = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));

        $forecasts = [];
        $intervalsPerDay = (int) (24 / self::INTERVAL_HOURS);
        $totalSteps = $days * $intervalsPerDay;
        $stationTempOffset = $stationIndex * -0.4;
        $phaseOffset = ($seed % 100) / 15.0;

        for ($step = 0; $step < $totalSteps; $step++) {
            $dayIndex = intdiv($step, $intervalsPerDay);
            $hour = ($step % $intervalsPerDay) * self::INTERVAL_HOURS;
            $timestamp = $baseDate->modify(sprintf('+%d hours', $step * self::INTERVAL_HOURS));

            $diurnalWave = sin((($hour - 8) / 24.0) * 2.0 * M_PI);
            $synopticWave = sin(($step / 14.0) + $phaseOffset);
            $noise = ($rng->getInt(-12, 12)) / 10.0;

            $temperatureC = round(
                $baseTempC + $stationTempOffset + (2.8 * $diurnalWave) + (2.4 * $synopticWave) + $noise,
                1,
            );

            $pressureBase = $climateProfile === 'mountain' ? 1012 : 1016;
            $pressureHpa = (int) round(
                $pressureBase + (10.0 * $synopticWave) + $rng->getInt(-3, 3),
            );
            $pressureHpa = max(990, min(1036, $pressureHpa));

            $windBase = match ($climateProfile) {
                'maritime' => 17.0,
                'mountain' => 14.5,
                default => 10.5,
            };
            $windSpeedKmh = round(
                max(2.0, $windBase + max(0.0, -$synopticWave) * 14.0 + ($rng->getInt(-25, 35) / 10.0)),
                1,
            );

            $humidityBase = match ($climateProfile) {
                'maritime' => 82,
                'basin' => 80,
                default => 76,
            };
            $humidity = (int) round(
                $humidityBase - (8.0 * $diurnalWave) + (7.0 * max(0.0, -$synopticWave)) + $rng->getInt(-4, 4),
            );
            $humidity = max(42, min(98, $humidity));

            $weatherCode = $this->resolveWeatherCode(
                $temperatureC,
                $pressureHpa,
                $windSpeedKmh,
                $humidity,
                $hour,
                $dayIndex,
                $climateProfile,
                $rng,
            );

            $forecasts[] = [
                'forecast_time' => $timestamp->format('Y-m-d H:i:s'),
                'interval_type' => '3h',
                'temperature_c' => $temperatureC,
                'wind_speed_kmh' => $windSpeedKmh,
                'humidity' => $humidity,
                'pressure_hpa' => $pressureHpa,
                'weather_code' => $weatherCode,
            ];
        }

        return $forecasts;
    }

    private function resolveWeatherCode(
        float $temperatureC,
        int $pressureHpa,
        float $windSpeedKmh,
        int $humidity,
        int $hour,
        int $dayIndex,
        string $climateProfile,
        \Random\Randomizer $rng,
    ): string {
        if ($pressureHpa <= 1009 && $windSpeedKmh >= 22.0 && $temperatureC > 1.0) {
            return 'storm';
        }

        if ($pressureHpa <= 1012 && $humidity >= 78) {
            return $temperatureC <= 0.5 ? 'snow' : 'rain';
        }

        if ($humidity >= 83 && $windSpeedKmh <= 12.5 && in_array($hour, [3, 6], true)) {
            return 'fog';
        }

        if ($climateProfile === 'mountain' && $temperatureC <= -1.0 && ($dayIndex % 2 === 1) && $humidity >= 75) {
            return 'snow';
        }

        if ($pressureHpa >= 1019 && $humidity <= 76) {
            return in_array($hour, [9, 12, 15], true) ? 'sun' : 'partly_cloudy';
        }

        if ($rng->getInt(1, 100) <= 35 && in_array($hour, [9, 12, 15], true)) {
            return 'partly_cloudy';
        }

        return 'clouds';
    }
}
