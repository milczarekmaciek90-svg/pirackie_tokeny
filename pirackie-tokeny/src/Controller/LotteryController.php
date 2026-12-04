<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\LotteryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/lottery')]
#[IsGranted('ROLE_USER')]
final class LotteryController extends AbstractController
{
    private const CSRF_TOKEN_ID = 'lottery_spin';

    public function __construct(
        private readonly LotteryService $lotteryService,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    #[Route('/pool', name: 'api_lottery_pool', methods: ['GET'])]
    public function pool(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'spin_cost' => $this->lotteryService->getSpinCost(),
            'token_balance' => $user->getTokenBalance(),
            'csrf_token' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
            'disclaimer' => 'Tokeny stanowią wyłącznie darmową walutę wirtualną bez wartości pieniężnej i nie ma możliwości zakupu ich za prawdziwe środki.',
            'pool' => $this->lotteryService->getPoolWithProbabilities(),
        ]);
    }

    #[Route('/spin', name: 'api_lottery_spin', methods: ['POST'])]
    public function spin(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $csrfToken = $request->headers->get('X-CSRF-TOKEN');
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $csrfToken)) {
            return $this->json(
                ['error' => 'Nieprawidłowy token bezpieczeństwa CSRF. Odśwież stronę i spróbuj ponownie.'],
                Response::HTTP_FORBIDDEN,
            );
        }

        try {
            $result = $this->lotteryService->drawForUser($user);
        } catch (\DomainException $exception) {
            return $this->json(
                [
                    'error' => $exception->getMessage(),
                    'token_balance' => $user->getTokenBalance(),
                    'spin_cost' => $this->lotteryService->getSpinCost(),
                ],
                Response::HTTP_BAD_REQUEST,
            );
        } catch (\RuntimeException $exception) {
            return $this->json(
                ['error' => $exception->getMessage()],
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        return $this->json($result, Response::HTTP_OK);
    }
}
