<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Forecast;
use App\Form\ForecastType;
use App\Repository\ForecastRepository;
use App\Repository\WeatherStationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/forecasts', name: 'admin_forecast_')]
#[IsGranted('ROLE_ADMIN')]
final class ForecastController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        ForecastRepository $forecastRepository,
        WeatherStationRepository $stationRepository,
    ): Response {
        $stationId = $request->query->getInt('station') ?: null;

        return $this->render('admin/forecast/index.html.twig', [
            'forecasts' => $forecastRepository->findForAdmin($stationId),
            'stations' => $stationRepository->findAllWithCity(),
            'selectedStationId' => $stationId,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $forecast = new Forecast();
        $form = $this->createForm(ForecastType::class, $forecast);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($forecast);
            $entityManager->flush();

            $this->addFlash('success', 'Dodano prognozę.');

            return $this->redirectToRoute('admin_forecast_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/forecast/new.html.twig', [
            'forecast' => $forecast,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Forecast $forecast): Response
    {
        return $this->render('admin/forecast/show.html.twig', [
            'forecast' => $forecast,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Forecast $forecast, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ForecastType::class, $forecast);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Zapisano zmiany.');

            return $this->redirectToRoute('admin_forecast_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/forecast/edit.html.twig', [
            'forecast' => $forecast,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Forecast $forecast, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $forecast->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($forecast);
            $entityManager->flush();

            $this->addFlash('success', 'Usunięto prognozę.');
        }

        return $this->redirectToRoute('admin_forecast_index', [], Response::HTTP_SEE_OTHER);
    }
}
