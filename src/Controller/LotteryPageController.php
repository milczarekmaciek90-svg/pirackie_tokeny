<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\InventoryItemRepository;
use App\Service\LotteryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class LotteryPageController extends AbstractController
{
    #[Route('/lottery', name: 'app_lottery_page', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(
        #[CurrentUser] User $user,
        InventoryItemRepository $inventoryItemRepository,
        CsrfTokenManagerInterface $csrfTokenManager,
    ): Response {
        $inventory = $inventoryItemRepository->findByUserWithCosmetics($user);

        return $this->render('lottery/index.html.twig', [
            'inventory' => $inventory,
            'inventoryCsrfToken' => $csrfTokenManager->getToken(InventoryController::CSRF_TOKEN_ID)->getValue(),
        ]);
    }

    #[Route('/contracts', name: 'app_contracts_page', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function contracts(
        #[CurrentUser] User $user,
        LotteryService $lotteryService,
        CsrfTokenManagerInterface $csrfTokenManager,
    ): Response {
        return $this->render('contracts/index.html.twig', [
            'contracts' => $lotteryService->getContractOverview($user),
            'requiredCount' => LotteryService::CONTRACT_REQUIRED_COUNT,
            'contractCsrfToken' => $csrfTokenManager->getToken(LotteryController::CONTRACT_CSRF_TOKEN_ID)->getValue(),
            'inventoryCsrfToken' => $csrfTokenManager->getToken(InventoryController::CSRF_TOKEN_ID)->getValue(),
        ]);
    }
}
