<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirectToRoute('admin_city_index');
    }

    #[Route('/admin/{path}', name: 'admin_not_found', requirements: ['path' => '.+'], priority: -100)]
    public function notFound(): never
    {
        throw $this->createNotFoundException();
    }
}
