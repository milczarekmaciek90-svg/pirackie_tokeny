<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CosmeticItem;
use App\Entity\User;
use App\Repository\CosmeticItemRepository;
use App\Service\CosmeticVisualResolver;
use App\Service\InventoryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ThemePreviewController extends AbstractController
{
    public function __construct(
        private readonly CosmeticItemRepository $cosmeticItemRepository,
        private readonly InventoryService $inventoryService,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    #[Route('/themes', name: 'app_themes_preview', methods: ['GET'])]
    public function index(): Response
    {
        $allThemes = $this->cosmeticItemRepository->findBy(
            ['type' => CosmeticItem::TYPE_THEME],
            ['id' => 'ASC'],
        );

        $totalWeight = 0.0;
        foreach ($this->cosmeticItemRepository->findAvailableForLottery() as $poolItem) {
            $totalWeight += $poolItem->getDropWeight();
        }

        $ownedIds = [];
        $activeTheme = null;
        $user = $this->getUser();
        $isLoggedIn = $user instanceof User;

        if ($isLoggedIn) {
            $grouped = $this->inventoryService->getUserInventoryGrouped($user);
            $activeTheme = $grouped['activeTheme'];
            foreach ($grouped['themes'] as $entry) {
                $itemId = $entry->getCosmeticItem()->getId();
                if ($itemId !== null) {
                    $ownedIds[$itemId] = true;
                }
            }
        }

        $themes = [];
        foreach ($allThemes as $item) {
            $id = $item->getId();
            $probability = ($totalWeight > 0.0 && $item->getDropWeight() > 0.0)
                ? round(($item->getDropWeight() / $totalWeight) * 100, 2)
                : 0.0;

            $themes[] = [
                'id' => $id,
                'name' => $item->getName(),
                'rarity' => $item->getRarity(),
                'slug' => $this->cosmeticVisualResolver->resolveThemeSlug($item),
                'cssPath' => $this->cosmeticVisualResolver->resolveValidatedThemeCssPath($item) ?? $item->getAssetPath(),
                'probability' => $probability,
                'owned' => $id !== null && isset($ownedIds[$id]),
                'active' => $activeTheme !== null && $activeTheme->getId() === $id,
            ];
        }

        return $this->render('themes/index.html.twig', [
            'themes' => $themes,
            'isLoggedIn' => $isLoggedIn,
            'activeTheme' => $activeTheme,
            'activeThemeCssPath' => $this->cosmeticVisualResolver->resolveValidatedThemeCssPath($activeTheme) ?? '',
            'csrfToken' => $isLoggedIn
                ? $this->csrfTokenManager->getToken(InventoryController::CSRF_TOKEN_ID)->getValue()
                : '',
        ]);
    }
}
