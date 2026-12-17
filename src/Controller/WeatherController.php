<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Forecast;
use App\Entity\User;
use App\Repository\CityRepository;
use App\Repository\ForecastRepository;
use App\Service\CosmeticVisualResolver;
use App\Service\InventoryService;
use App\Service\WeatherDataGenerator;
use App\Service\WeatherDataImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WeatherController extends AbstractController
{
    public function __construct(
        private readonly CityRepository $cityRepository,
        private readonly ForecastRepository $forecastRepository,
        private readonly WeatherDataGenerator $weatherDataGenerator,
        private readonly WeatherDataImporter $weatherDataImporter,
        private readonly InventoryService $inventoryService,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
        private readonly TranslatorInterface $translator,
        private readonly string $projectDir,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        $cities = $this->loadNormalizedCities();
        $user = $this->getUser();
        $activeCharacterItem = $user instanceof User
            ? $this->inventoryService->getActiveCosmetics($user)['character']
            : null;
        $activeCharacter = $this->cosmeticVisualResolver->resolveCharacterVisuals($activeCharacterItem);

        $weatherQuotes = [
            'sun' => $this->translator->trans('characters.brainrot.sun'),
            'clouds' => $this->translator->trans('characters.brainrot.clouds'),
            'partly_cloudy' => $this->translator->trans('characters.brainrot.clouds'),
            'rain' => $this->translator->trans('characters.brainrot.rain'),
            'snow' => $this->translator->trans('characters.brainrot.snow'),
            'storm' => $this->translator->trans('characters.brainrot.storm'),
            'fog' => $this->translator->trans('characters.brainrot.fog'),
        ];

        return $this->render('weather/index.html.twig', [
            'citiesJson' => json_encode($cities, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'activeCharacter' => $activeCharacter,
            'activeCharacterJson' => json_encode($activeCharacter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'weatherQuotesJson' => json_encode($weatherQuotes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    #[Route('/api/weather', name: 'api_weather_data', methods: ['GET'])]
    public function apiData(): JsonResponse
    {
        return $this->json([
            'cities' => $this->loadNormalizedCities(),
        ]);
    }

    #[Route('/api/cities', name: 'api_cities_list', methods: ['GET'])]
    public function apiCities(Request $request): JsonResponse
    {
        $query = trim((string) $request->query->get('q', ''));
        $limitRaw = trim((string) $request->query->get('limit', ''));
        $limit = null;

        if ($limitRaw !== '') {
            if (!ctype_digit($limitRaw) || (int) $limitRaw <= 0) {
                return $this->json(
                    ['error' => 'Parametr limit musi być dodatnią liczbą całkowitą.'],
                    Response::HTTP_BAD_REQUEST,
                );
            }
            $limit = (int) $limitRaw;
        }

        $cities = $this->ensureCitiesLoaded();
        $forecastCityMap = array_flip($this->forecastRepository->findCityIdsWithForecasts());

        $queryLower = mb_strtolower($query);
        $querySlug = $this->slugify($query);

        $items = [];
        foreach ($cities as $city) {
            $cityId = $city->getId();
            if ($cityId === null) {
                continue;
            }

            $slug = $this->slugify($city->getName());
            if ($query !== '') {
                $nameLower = mb_strtolower($city->getName());
                $countryLower = mb_strtolower($city->getCountry());
                $matchesQuery = str_contains($nameLower, $queryLower)
                    || str_contains($countryLower, $queryLower)
                    || ($querySlug !== '' && str_contains($slug, $querySlug));

                if (!$matchesQuery) {
                    continue;
                }
            }

            $stations = $city->getWeatherStations();
            $activeStationsCount = 0;
            foreach ($stations as $station) {
                if ($station->isActive()) {
                    $activeStationsCount++;
                }
            }

            $items[] = [
                'id' => $cityId,
                'slug' => $slug,
                'name' => $city->getName(),
                'country' => $city->getCountry(),
                'latitude' => $city->getLatitude(),
                'longitude' => $city->getLongitude(),
                'stations_count' => $stations->count(),
                'active_stations_count' => $activeStationsCount,
                'has_forecast' => isset($forecastCityMap[$cityId]),
            ];
        }

        if ($limit !== null) {
            $items = array_slice($items, 0, $limit);
        }

        return $this->json([
            'count' => count($items),
            'cities' => $items,
        ]);
    }

    #[Route('/api/cities/{city}/forecast', name: 'api_city_forecast', methods: ['GET'])]
    public function apiCityForecast(string $city, Request $request): JsonResponse
    {
        $daysRaw = trim((string) $request->query->get('days', ''));
        $days = null;
        if ($daysRaw !== '') {
            if (!ctype_digit($daysRaw) || (int) $daysRaw < 1 || (int) $daysRaw > 30) {
                return $this->json(
                    ['error' => 'Parametr days musi być liczbą całkowitą od 1 do 30.'],
                    Response::HTTP_BAD_REQUEST,
                );
            }
            $days = (int) $daysRaw;
        }

        $dateParam = trim((string) $request->query->get('date', ''));
        if ($dateParam !== '') {
            $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateParam);
            $lastErrors = \DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($lastErrors) && ($lastErrors['warning_count'] > 0 || $lastErrors['error_count'] > 0);
            if (!$parsedDate instanceof \DateTimeImmutable || $hasErrors || $parsedDate->format('Y-m-d') !== $dateParam) {
                return $this->json(
                    ['error' => 'Parametr date musi mieć format RRRR-MM-DD.'],
                    Response::HTTP_BAD_REQUEST,
                );
            }
        }

        $view = trim((string) $request->query->get('view', 'all'));
        if ($view === '') {
            $view = 'all';
        }
        if (!in_array($view, ['all', 'daily', 'intervals'], true)) {
            return $this->json(
                ['error' => 'Parametr view musi mieć wartość: all, daily lub intervals.'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        $cities = $this->ensureCitiesLoaded();
        $matchedCity = null;
        $trimmedCity = trim($city);
        $citySlug = $this->slugify($trimmedCity);
        $cityLower = mb_strtolower($trimmedCity);

        if (ctype_digit($trimmedCity)) {
            $targetId = (int) $trimmedCity;
            foreach ($cities as $candidate) {
                if ($candidate->getId() === $targetId) {
                    $matchedCity = $candidate;
                    break;
                }
            }
        }

        if ($matchedCity === null) {
            foreach ($cities as $candidate) {
                if ($this->slugify($candidate->getName()) === $citySlug || mb_strtolower($candidate->getName()) === $cityLower) {
                    $matchedCity = $candidate;
                    break;
                }
            }
        }

        if ($matchedCity === null || $matchedCity->getId() === null) {
            return $this->json(
                [
                    'error' => 'Nie znaleziono miejscowości.',
                    'query' => $city,
                ],
                Response::HTTP_NOT_FOUND,
            );
        }

        $cityPayload = [
            'id' => $matchedCity->getId(),
            'slug' => $this->slugify($matchedCity->getName()),
            'name' => $matchedCity->getName(),
            'country' => $matchedCity->getCountry(),
            'latitude' => $matchedCity->getLatitude(),
            'longitude' => $matchedCity->getLongitude(),
        ];

        $forecasts = $this->forecastRepository->findByCityIdWithStation($matchedCity->getId());
        if ($forecasts === []) {
            return $this->json(
                [
                    'error' => 'Brak prognozy dla wybranej miejscowości.',
                    'city' => $cityPayload,
                ],
                Response::HTTP_NOT_FOUND,
            );
        }

        $formatted = $this->formatCityFromEntities($matchedCity, $forecasts);
        $daily = $formatted['daily'];
        $intervals = $formatted['intervals'];

        if ($dateParam !== '') {
            $daily = array_values(array_filter(
                $daily,
                static fn (array $entry): bool => $entry['date'] === $dateParam,
            ));
            $intervals = array_values(array_filter(
                $intervals,
                static fn (array $entry): bool => $entry['date'] === $dateParam,
            ));

            if ($daily === [] && $intervals === []) {
                return $this->json(
                    [
                        'error' => 'Brak prognozy dla podanej daty.',
                        'date' => $dateParam,
                    ],
                    Response::HTTP_NOT_FOUND,
                );
            }
        } elseif ($days !== null) {
            $daily = array_slice($daily, 0, $days);
            $allowedDates = array_flip(array_column($daily, 'date'));
            $intervals = array_values(array_filter(
                $intervals,
                static fn (array $entry): bool => isset($allowedDates[$entry['date']]),
            ));
        }

        $responsePayload = [
            'city' => $cityPayload,
            'station' => $formatted['station'],
            'current' => $intervals[0] ?? ($daily[0] ?? null),
        ];

        if ($view === 'all' || $view === 'daily') {
            $responsePayload['daily'] = $daily;
        }

        if ($view === 'all' || $view === 'intervals') {
            $responsePayload['intervals'] = $intervals;
        }

        $responsePayload['meta'] = [
            'days_count' => count($daily),
            'intervals_count' => count($intervals),
            'disclaimer' => $this->translator->trans('footer.demo_disclaimer'),
        ];

        return $this->json($responsePayload);
    }

    private function ensureCitiesLoaded(): array
    {
        $dbCities = $this->cityRepository->findAllWithStations();

        if ($dbCities === []) {
            $this->bootstrapDatabaseFromJson();
            $dbCities = $this->cityRepository->findAllWithStations();
        }

        return $dbCities;
    }

    private function loadNormalizedCities(): array
    {
        $dbCities = $this->cityRepository->findBy([], ['name' => 'ASC']);

        if ($dbCities === []) {
            $this->bootstrapDatabaseFromJson();
            $dbCities = $this->cityRepository->findBy([], ['name' => 'ASC']);
        }

        $result = [];
        foreach ($dbCities as $city) {
            $cityId = $city->getId();
            if ($cityId === null) {
                continue;
            }

            $forecasts = $this->forecastRepository->findByCityIdWithStation($cityId);
            if ($forecasts === []) {
                continue;
            }

            $result[] = $this->formatCityFromEntities($city, $forecasts);
        }

        return $result;
    }

    private function bootstrapDatabaseFromJson(): void
    {
        $filePath = rtrim($this->projectDir, '/\\') . '/data/generated_weather.json';
        $dataset = null;

        if (is_file($filePath)) {
            $raw = file_get_contents($filePath);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['cities']) && is_array($decoded['cities'])) {
                    $dataset = $decoded;
                }
            }
        }

        if ($dataset === null) {
            $dataset = $this->weatherDataGenerator->generateDataset(7);
        }

        $this->weatherDataImporter->import($dataset);
    }

    private function formatCityFromEntities(City $city, array $forecasts): array
    {
        $intervals = [];
        $groupedByDate = [];
        $stationLabel = '';

        foreach ($forecasts as $forecast) {
            $station = $forecast->getWeatherStation();
            if ($stationLabel === '' && $station !== null) {
                $stationLabel = sprintf('%s (%s)', $station->getName(), $station->getCode());
            }

            $dt = $forecast->getForecastTime();
            $date = $dt->format('Y-m-d');
            $time = $dt->format('H:i');
            $code = $this->normalizeWeatherCode($forecast->getWeatherState());

            $entry = [
                'date' => $date,
                'time' => $time,
                'weatherCode' => $code,
                'condition' => $this->translateWeatherState($code),
                'tempC' => round($forecast->getTemperature(), 1),
                'humidity' => $forecast->getHumidity(),
                'windKmh' => round($forecast->getWindSpeed(), 1),
                'pressureHpa' => $forecast->getPressure(),
            ];

            $intervals[] = $entry;
            $groupedByDate[$date][] = $entry;
        }

        $daily = [];
        foreach ($groupedByDate as $date => $slots) {
            $temps = array_column($slots, 'tempC');
            $humidities = array_column($slots, 'humidity');
            $winds = array_column($slots, 'windKmh');
            $pressures = array_column($slots, 'pressureHpa');
            $codes = array_column($slots, 'weatherCode');
            $dominantCode = $this->pickDominantCode($codes);

            $daily[] = [
                'date' => $date,
                'weatherCode' => $dominantCode,
                'condition' => $this->translateWeatherState($dominantCode),
                'tempC' => round(array_sum($temps) / count($temps), 1),
                'minC' => round(min($temps), 1),
                'maxC' => round(max($temps), 1),
                'humidity' => (int) round(array_sum($humidities) / count($humidities)),
                'windKmh' => round(array_sum($winds) / count($winds), 1),
                'pressureHpa' => (int) round(array_sum($pressures) / count($pressures)),
            ];
        }

        return [
            'slug' => $this->slugify($city->getName()),
            'name' => $city->getName(),
            'country' => $city->getCountry(),
            'station' => $stationLabel,
            'daily' => $daily,
            'intervals' => $intervals,
        ];
    }

    private function normalizeWeatherCode(string $code): string
    {
        return $code === 'partly_cloudy' ? 'clouds' : $code;
    }

    private function translateWeatherState(string $code): string
    {
        $key = 'weather.states.' . $code;
        $translated = $this->translator->trans($key);

        return $translated !== $key ? $translated : $code;
    }

    private function pickDominantCode(array $codes): string
    {
        foreach (['storm', 'snow', 'rain'] as $priority) {
            if (in_array($priority, $codes, true)) {
                return $priority;
            }
        }

        $counts = array_count_values($codes);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function slugify(string $name): string
    {
        $map = [
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
            'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        ];
        $lower = strtr(mb_strtolower(trim($name)), $map);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $lower), '-');
    }
}
