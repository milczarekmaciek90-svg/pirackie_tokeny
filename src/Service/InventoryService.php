<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CosmeticItem;
use App\Entity\InventoryItem;
use App\Entity\User;
use App\Repository\InventoryItemRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class InventoryService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InventoryItemRepository $inventoryItemRepository,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
    ) {
    }

    public function getUserInventoryGrouped(User $user): array
    {
        $items = $this->inventoryItemRepository->findByUserWithCosmetics($user);

        $characters = [];
        $themes = [];
        $activeCharacter = null;
        $activeTheme = null;

        foreach ($items as $entry) {
            $cosmetic = $entry->getCosmeticItem();
            if ($cosmetic->getType() === CosmeticItem::TYPE_CHARACTER) {
                $characters[] = $entry;
                if ($entry->isActive() && $activeCharacter === null) {
                    $activeCharacter = $cosmetic;
                }
            } elseif ($cosmetic->getType() === CosmeticItem::TYPE_THEME) {
                $themes[] = $entry;
                if ($entry->isActive() && $activeTheme === null) {
                    $activeTheme = $cosmetic;
                }
            }
        }

        return [
            'characters' => $characters,
            'themes' => $themes,
            'activeCharacter' => $activeCharacter,
            'activeTheme' => $activeTheme,
            'all' => $items,
        ];
    }

    public function getActiveCosmetics(User $user): array
    {
        $activeTheme = null;
        $activeCharacter = null;

        foreach ($this->inventoryItemRepository->findActiveByUser($user) as $entry) {
            $cosmetic = $entry->getCosmeticItem();
            if ($cosmetic->getType() === CosmeticItem::TYPE_THEME && $activeTheme === null) {
                $activeTheme = $cosmetic;
            } elseif ($cosmetic->getType() === CosmeticItem::TYPE_CHARACTER && $activeCharacter === null) {
                $activeCharacter = $cosmetic;
            }
        }

        return [
            'theme' => $activeTheme,
            'character' => $activeCharacter,
        ];
    }

    public function activateItem(User $user, int $cosmeticItemId): InventoryItem
    {
        $userId = $user->getId();
        if ($userId === null) {
            throw new \InvalidArgumentException('Użytkownik musi być zapisany w bazie danych.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($userId, $cosmeticItemId): InventoryItem {
            $lockedUser = $this->entityManager->find(User::class, $userId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedUser === null) {
                throw new \RuntimeException('Nie znaleziono konta użytkownika.');
            }

            $inventoryItem = $this->inventoryItemRepository->findOneByUserAndItemWithCosmetic($userId, $cosmeticItemId);
            if ($inventoryItem === null || $inventoryItem->getQuantity() <= 0) {
                throw new \DomainException('Nie posiadasz tego przedmiotu w swoim ekwipunku.');
            }

            $type = $inventoryItem->getCosmeticItem()->getType();
            $currentlyActive = $this->inventoryItemRepository->findActiveByUserAndType($userId, $type);
            foreach ($currentlyActive as $activeEntry) {
                $activeEntry->setIsActive(false);
            }

            $inventoryItem->setIsActive(true);

            return $inventoryItem;
        });
    }

    public function deactivateType(User $user, string $type): void
    {
        if (!in_array($type, CosmeticItem::TYPES, true)) {
            throw new \InvalidArgumentException('Nieobsługiwany typ przedmiotu kosmetycznego.');
        }

        $userId = $user->getId();
        if ($userId === null) {
            throw new \InvalidArgumentException('Użytkownik musi być zapisany w bazie danych.');
        }

        $this->entityManager->wrapInTransaction(function () use ($userId, $type): void {
            $lockedUser = $this->entityManager->find(User::class, $userId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedUser === null) {
                throw new \RuntimeException('Nie znaleziono konta użytkownika.');
            }

            $currentlyActive = $this->inventoryItemRepository->findActiveByUserAndType($userId, $type);
            foreach ($currentlyActive as $activeEntry) {
                $activeEntry->setIsActive(false);
            }
        });
    }

    public function serializeActiveState(User $user): array
    {
        $active = $this->getActiveCosmetics($user);
        $theme = $active['theme'];
        $themeCssPath = $this->cosmeticVisualResolver->resolveValidatedThemeCssPath($theme);

        return [
            'active_theme' => $theme !== null ? [
                'id' => $theme->getId(),
                'name' => $theme->getName(),
                'slug' => $this->cosmeticVisualResolver->resolveThemeSlug($theme),
                'css_path' => $themeCssPath,
            ] : null,
            'active_theme_css_path' => $themeCssPath,
            'active_character' => $this->cosmeticVisualResolver->resolveCharacterVisuals($active['character']),
        ];
    }
}
