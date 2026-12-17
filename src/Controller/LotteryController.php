<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\InventoryService;
use App\Service\LotteryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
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
    public const CONTRACT_CSRF_TOKEN_ID = 'lottery_contract';

    public function __construct(
        private readonly LotteryService $lotteryService,
        private readonly InventoryService $inventoryService,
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

    #[Route('/contracts', name: 'api_lottery_contracts', methods: ['GET'])]
    public function contracts(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'required_count' => LotteryService::CONTRACT_REQUIRED_COUNT,
            'csrf_token' => $this->csrfTokenManager->getToken(self::CONTRACT_CSRF_TOKEN_ID)->getValue(),
            'contracts' => $this->lotteryService->getContractOverview($user),
        ]);
    }

    #[Route('/contract', name: 'api_lottery_contract', methods: ['POST'])]
    public function contract(Request $request, #[CurrentUser] User $user): Response
    {
        $csrfToken = $request->headers->get('X-CSRF-TOKEN');
        if ($csrfToken === null || $csrfToken === '') {
            $submittedToken = $request->request->get('_token');
            $csrfToken = is_string($submittedToken) ? $submittedToken : null;
        }

        if (!$this->isCsrfTokenValid(self::CONTRACT_CSRF_TOKEN_ID, $csrfToken)) {
            $message = 'Nieprawidłowy token bezpieczeństwa CSRF. Odśwież stronę i spróbuj ponownie.';
            if ($this->wantsJson($request)) {
                return $this->json(['error' => $message], Response::HTTP_FORBIDDEN);
            }

            $this->addFlash('error', $message);

            return $this->redirectToContracts();
        }

        $rarity = $this->extractRarityFromRequest($request);

        try {
            $result = $this->lotteryService->tradeUpThemes($user, $rarity);
        } catch (\InvalidArgumentException|\DomainException $exception) {
            if ($this->wantsJson($request)) {
                return $this->json(
                    ['error' => $exception->getMessage()],
                    Response::HTTP_BAD_REQUEST,
                );
            }

            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToContracts();
        } catch (\RuntimeException $exception) {
            if ($this->wantsJson($request)) {
                return $this->json(
                    ['error' => $exception->getMessage()],
                    Response::HTTP_SERVICE_UNAVAILABLE,
                );
            }

            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToContracts();
        }

        $assetPath = (string) ($result['item']['asset_path'] ?? '');
        $themeSlug = pathinfo($assetPath, PATHINFO_FILENAME);
        $result['item']['theme_slug'] = $themeSlug !== '' ? $themeSlug : 'default';
        $result['contracts'] = $this->lotteryService->getContractOverview($user);
        $result['active_theme_css_path'] = $this->inventoryService->serializeActiveState($user)['active_theme_css_path'];

        if ($this->wantsJson($request)) {
            return $this->json($result, Response::HTTP_OK);
        }

        $this->addFlash('success', sprintf(
            'Zrealizowano kontrakt wymiany! Otrzymano: %s.',
            (string) ($result['item']['name'] ?? ''),
        ));

        return $this->redirectToContracts();
    }

    private function extractRarityFromRequest(Request $request): string
    {
        $rawContent = trim($request->getContent());
        if ($rawContent !== '' && str_starts_with($rawContent, '{')) {
            try {
                $decoded = json_decode($rawContent, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded) && isset($decoded['rarity']) && is_string($decoded['rarity'])) {
                    return trim($decoded['rarity']);
                }
            } catch (\JsonException) {
            }
        }

        $param = $request->request->get('rarity');

        return is_string($param) ? trim($param) : '';
    }

    private function wantsJson(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $accept = (string) $request->headers->get('Accept', '');

        return str_contains($accept, 'application/json');
    }

    private function redirectToContracts(): RedirectResponse
    {
        return $this->redirectToRoute('app_contracts_page', [], Response::HTTP_SEE_OTHER);
    }
}
