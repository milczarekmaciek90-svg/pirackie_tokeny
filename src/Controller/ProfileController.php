<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CosmeticItem;
use App\Entity\User;
use App\Repository\CosmeticItemRepository;
use App\Service\CosmeticVisualResolver;
use App\Service\InventoryService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    private const LANGUAGE_CSRF_ID = 'profile_language';

    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly CosmeticItemRepository $cosmeticItemRepository,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/profile', name: 'app_user_profile', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        $grouped = $this->inventoryService->getUserInventoryGrouped($user);

        $totalCharacters = $this->cosmeticItemRepository->count(['type' => CosmeticItem::TYPE_CHARACTER]);
        $totalThemes = $this->cosmeticItemRepository->count(['type' => CosmeticItem::TYPE_THEME]);
        $ownedCharacters = count($grouped['characters']);
        $ownedThemes = count($grouped['themes']);

        $totalCopies = 0;
        foreach ($grouped['all'] as $entry) {
            $totalCopies += $entry->getQuantity();
        }
        $duplicateCopies = max(0, $totalCopies - ($ownedCharacters + $ownedThemes));

        $today = new \DateTimeImmutable('today');

        return $this->render('profile/index.html.twig', [
            'user' => $user,
            'activeCharacter' => $grouped['activeCharacter'],
            'activeTheme' => $grouped['activeTheme'],
            'activeCharacterVisuals' => $this->cosmeticVisualResolver->resolveCharacterVisuals($grouped['activeCharacter']),
            'ownedCharacters' => $ownedCharacters,
            'totalCharacters' => $totalCharacters,
            'charactersPercent' => $totalCharacters > 0 ? (int) round(($ownedCharacters / $totalCharacters) * 100) : 0,
            'ownedThemes' => $ownedThemes,
            'totalThemes' => $totalThemes,
            'themesPercent' => $totalThemes > 0 ? (int) round(($ownedThemes / $totalThemes) * 100) : 0,
            'totalCopies' => $totalCopies,
            'duplicateCopies' => $duplicateCopies,
            'dailyRewardReceived' => $user->hasReceivedDailyRewardOn($today),
        ]);
    }

    #[Route('/profile/language', name: 'app_profile_language', methods: ['POST'])]
    public function updateLanguage(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $token = $request->request->get('_token');
        if (!is_string($token) || !$this->isCsrfTokenValid(self::LANGUAGE_CSRF_ID, $token)) {
            $this->addFlash('error', $this->translator->trans('profile.error_csrf'));

            return $this->redirectToRoute('app_user_profile');
        }

        $language = $request->request->get('language');
        if (!is_string($language) || !in_array($language, User::SUPPORTED_LANGUAGES, true)) {
            $this->addFlash('error', $this->translator->trans('profile.language_invalid'));

            return $this->redirectToRoute('app_user_profile');
        }

        $user->setPreferredLanguage($language);
        $this->entityManager->flush();

        if ($request->hasSession()) {
            $request->getSession()->set('_locale', $language);
        }

        $this->addFlash('success', $this->translator->trans('profile.language_saved', [], null, $language));

        return $this->redirectToRoute('app_user_profile');
    }
}
