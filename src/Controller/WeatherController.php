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
