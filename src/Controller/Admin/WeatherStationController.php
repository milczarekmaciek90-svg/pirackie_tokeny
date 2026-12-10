<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\WeatherStation;
use App\Form\WeatherStationType;
use App\Repository\WeatherStationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/stations', name: 'admin_station_')]
#[IsGranted('ROLE_ADMIN')]
final class WeatherStationController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(WeatherStationRepository $stationRepository): Response
    {
        return $this->render('admin/weather_station/index.html.twig', [
            'stations' => $stationRepository->findAllWithCity(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $station = new WeatherStation();
        $form = $this->createForm(WeatherStationType::class, $station);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($station);
            $entityManager->flush();

            $this->addFlash('success', 'Dodano stację pomiarową.');

            return $this->redirectToRoute('admin_station_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/weather_station/new.html.twig', [
            'station' => $station,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(WeatherStation $station): Response
    {
        return $this->render('admin/weather_station/show.html.twig', [
            'station' => $station,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, WeatherStation $station, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(WeatherStationType::class, $station);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Zapisano zmiany.');

            return $this->redirectToRoute('admin_station_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/weather_station/edit.html.twig', [
            'station' => $station,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, WeatherStation $station, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $station->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($station);
            $entityManager->flush();

            $this->addFlash('success', 'Usunięto stację pomiarową.');
        }

        return $this->redirectToRoute('admin_station_index', [], Response::HTTP_SEE_OTHER);
    }
}
