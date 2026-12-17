<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\CityRepository;
use App\Repository\CosmeticItemRepository;
use App\Repository\ForecastRepository;
use App\Repository\UserRepository;
use App\Repository\WeatherStationRepository;
use App\Service\WeatherDataGenerator;
use App\Service\WeatherDataImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly CityRepository $cityRepository,
        private readonly WeatherStationRepository $stationRepository,
        private readonly ForecastRepository $forecastRepository,
        private readonly UserRepository $userRepository,
        private readonly CosmeticItemRepository $cosmeticItemRepository,
        private readonly WeatherDataGenerator $weatherDataGenerator,
        private readonly WeatherDataImporter $weatherDataImporter,
    ) {
    }

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(): Response
    {
        $cities = $this->cityRepository->findAllWithStations();
        $stations = $this->stationRepository->findAll();
        $users = $this->userRepository->findBy([], ['id' => 'ASC']);
        $forecastsCountByCity = $this->forecastRepository->countByCityMap();

        $activeStations = 0;
        $inactiveStations = 0;
        foreach ($stations as $station) {
            if ($station->isActive()) {
                $activeStations++;
            } else {
                $inactiveStations++;
            }
        }

        $adminsCount = 0;
        foreach ($users as $account) {
            if (in_array(User::ROLE_ADMIN, $account->getRoles(), true)) {
                $adminsCount++;
            }
        }

        $citySummaries = [];
        foreach ($cities as $city) {
            $cityId = $city->getId();
            $cityStations = $city->getWeatherStations();
            $cityActiveStations = 0;
            foreach ($cityStations as $station) {
                if ($station->isActive()) {
                    $cityActiveStations++;
                }
            }

            $citySummaries[] = [
                'id' => $cityId,
                'name' => $city->getName(),
                'country' => $city->getCountry(),
                'stationsCount' => $cityStations->count(),
                'activeStationsCount' => $cityActiveStations,
                'forecastsCount' => $cityId !== null ? ($forecastsCountByCity[$cityId] ?? 0) : 0,
            ];
        }

        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                'cities' => count($cities),
                'stations' => count($stations),
                'activeStations' => $activeStations,
                'inactiveStations' => $inactiveStations,
                'forecasts' => $this->forecastRepository->count([]),
                'users' => count($users),
                'admins' => $adminsCount,
                'cosmetics' => $this->cosmeticItemRepository->count([]),
            ],
            'citySummaries' => $citySummaries,
            'recentForecasts' => $this->forecastRepository->findForAdmin(null, 10),
            'users' => $users,
        ]);
    }

    #[Route('/admin/weather/refresh', name: 'admin_weather_refresh', methods: ['POST'])]
    public function refreshWeather(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_weather_refresh', $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Nieprawidłowy token bezpieczeństwa CSRF.');

            return $this->redirectToRoute('admin_dashboard', [], Response::HTTP_SEE_OTHER);
        }

        $dataset = $this->weatherDataGenerator->generateDataset(7);
        $importedForecasts = $this->weatherDataImporter->import($dataset);

        $citiesCount = count($dataset['cities']);
        $stationsCount = 0;
        foreach ($dataset['cities'] as $cityData) {
            $stationsCount += count($cityData['stations'] ?? []);
        }

        $this->addFlash('success', sprintf(
            'Odświeżono dane pogodowe na 7 dni (miejscowości: %d, stacje: %d, prognozy: %d).',
            $citiesCount,
            $stationsCount,
            $importedForecasts,
        ));

        return $this->redirectToRoute('admin_dashboard', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/{path}', name: 'admin_not_found', requirements: ['path' => '.+'], priority: -100)]
    public function notFound(): never
    {
        throw $this->createNotFoundException();
    }
}
