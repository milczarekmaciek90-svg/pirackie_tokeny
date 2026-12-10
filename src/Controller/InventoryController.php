<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CosmeticItem;
use App\Entity\User;
use App\Service\CosmeticVisualResolver;
use App\Service\InventoryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
final class InventoryController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'inventory_equip';

    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/inventory', name: 'app_inventory_page', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        $grouped = $this->inventoryService->getUserInventoryGrouped($user);

        return $this->render('inventory/index.html.twig', [
            'characters' => $grouped['characters'],
            'themes' => $grouped['themes'],
            'activeCharacter' => $grouped['activeCharacter'],
            'activeTheme' => $grouped['activeTheme'],
            'activeCharacterVisuals' => $this->cosmeticVisualResolver->resolveCharacterVisuals($grouped['activeCharacter']),
            'csrfToken' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
        ]);
    }

    #[Route('/api/inventory', name: 'api_inventory_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $grouped = $this->inventoryService->getUserInventoryGrouped($user);
        $state = $this->inventoryService->serializeActiveState($user);

        $items = [];
        foreach ($grouped['all'] as $entry) {
            $cosmetic = $entry->getCosmeticItem();
            $items[] = [
                'id' => $cosmetic->getId(),
                'name' => $cosmetic->getName(),
                'type' => $cosmetic->getType(),
                'rarity' => $cosmetic->getRarity(),
                'asset_path' => $cosmetic->getAssetPath(),
                'quantity' => $entry->getQuantity(),
                'is_active' => $entry->isActive(),
                'preview_url' => $this->cosmeticVisualResolver->resolvePreviewUrl($cosmetic),
                'theme_slug' => $cosmetic->getType() === CosmeticItem::TYPE_THEME
                    ? $this->cosmeticVisualResolver->resolveThemeSlug($cosmetic)
                    : null,
            ];
        }

        return $this->json([
            'csrf_token' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
            'active_theme' => $state['active_theme'],
            'active_theme_css_path' => $state['active_theme_css_path'],
            'active_character' => $state['active_character'],
            'items' => $items,
        ]);
    }

    #[Route('/api/inventory/{id}/activate', name: 'api_inventory_activate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function activate(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isRequestCsrfValid($request)) {
            $errorMsg = $this->translator->trans('inventory.error_csrf');
            if ($this->wantsJson($request)) {
                return $this->json(['error' => $errorMsg], Response::HTTP_FORBIDDEN);
            }

            $this->addFlash('error', $errorMsg);

            return $this->redirectBack($request);
        }

        try {
            $activated = $this->inventoryService->activateItem($user, $id);
        } catch (\DomainException $exception) {
            if ($this->wantsJson($request)) {
                return $this->json(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', $exception->getMessage());

            return $this->redirectBack($request);
        }

        $cosmetic = $activated->getCosmeticItem();
        $message = $this->translator->trans('inventory.activated_success', ['%name%' => $cosmetic->getName()]);

        if ($this->wantsJson($request)) {
            $state = $this->inventoryService->serializeActiveState($user);

            return $this->json([
                'message' => $message,
                'activated_item' => [
                    'id' => $cosmetic->getId(),
                    'name' => $cosmetic->getName(),
                    'type' => $cosmetic->getType(),
                    'rarity' => $cosmetic->getRarity(),
                    'asset_path' => $cosmetic->getAssetPath(),
                    'preview_url' => $this->cosmeticVisualResolver->resolvePreviewUrl($cosmetic),
                    'theme_slug' => $cosmetic->getType() === CosmeticItem::TYPE_THEME
                        ? $this->cosmeticVisualResolver->resolveThemeSlug($cosmetic)
                        : null,
                ],
                'active_theme' => $state['active_theme'],
                'active_theme_css_path' => $state['active_theme_css_path'],
                'active_character' => $state['active_character'],
            ]);
        }

        $this->addFlash('success', $message);

        return $this->redirectBack($request);
    }

    #[Route('/api/inventory/deactivate/{type}', name: 'api_inventory_deactivate', requirements: ['type' => 'motyw|postac'], methods: ['POST'])]
    public function deactivate(string $type, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isRequestCsrfValid($request)) {
            $errorMsg = $this->translator->trans('inventory.error_csrf');
            if ($this->wantsJson($request)) {
                return $this->json(['error' => $errorMsg], Response::HTTP_FORBIDDEN);
            }

            $this->addFlash('error', $errorMsg);

            return $this->redirectBack($request);
        }

        $this->inventoryService->deactivateType($user, $type);

        $messageKey = $type === CosmeticItem::TYPE_THEME
            ? 'inventory.deactivated_theme_success'
            : 'inventory.deactivated_character_success';
        $message = $this->translator->trans($messageKey);

        if ($this->wantsJson($request)) {
            $state = $this->inventoryService->serializeActiveState($user);

            return $this->json([
                'message' => $message,
                'deactivated_type' => $type,
                'active_theme' => $state['active_theme'],
                'active_theme_css_path' => $state['active_theme_css_path'],
                'active_character' => $state['active_character'],
            ]);
        }

        $this->addFlash('success', $message);

        return $this->redirectBack($request);
    }

    private function isRequestCsrfValid(Request $request): bool
    {
        $token = $request->headers->get('X-CSRF-TOKEN');
        if ($token === null || $token === '') {
            $submitted = $request->request->get('_token');
            $token = is_string($submitted) ? $submitted : null;
        }

        return $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token);
    }

    private function wantsJson(Request $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return true;
        }

        $accept = (string) $request->headers->get('Accept', '');

        return str_contains($accept, 'application/json');
    }

    private function redirectBack(Request $request): RedirectResponse
    {
        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '' && str_starts_with($referer, $request->getSchemeAndHttpHost())) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_inventory_page');
    }
}
