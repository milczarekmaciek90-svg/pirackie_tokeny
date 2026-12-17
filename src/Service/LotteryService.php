<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CosmeticItem;
use App\Entity\InventoryItem;
use App\Entity\User;
use App\Repository\CosmeticItemRepository;
use App\Repository\InventoryItemRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class LotteryService
{
    public const DEFAULT_SPIN_COST = 100;
    private const WEIGHT_SCALE = 10000;
    public const CONTRACT_REQUIRED_COUNT = 10;

    private const NEXT_RARITY_MAP = [
        CosmeticItem::RARITY_COMMON => CosmeticItem::RARITY_RARE,
        CosmeticItem::RARITY_RARE => CosmeticItem::RARITY_EPIC,
        CosmeticItem::RARITY_EPIC => CosmeticItem::RARITY_LEGENDARY,
    ];
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CosmeticItemRepository $cosmeticItemRepository,
        private readonly InventoryItemRepository $inventoryItemRepository,
        private readonly int $spinCost = self::DEFAULT_SPIN_COST,
    ) {
        if ($spinCost <= 0) {
            throw new \InvalidArgumentException('Koszt losowania musi być dodatni.');
        }
    }

    public function getSpinCost(): int
    {
        return $this->spinCost;
    }

    public function drawForUser(User $user): array
    {
        $userId = $user->getId();
        if ($userId === null) {
            throw new \InvalidArgumentException('Użytkownik musi być zapisany w bazie danych.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($userId): array {
            $lockedUser = $this->entityManager->find(User::class, $userId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedUser === null) {
                throw new \RuntimeException('Nie znaleziono konta użytkownika.');
            }

            if ($lockedUser->getTokenBalance() < $this->spinCost) {
                throw new \DomainException(sprintf(
                    'Niewystarczająca liczba tokenów (masz %d, wymagane %d).',
                    $lockedUser->getTokenBalance(),
                    $this->spinCost,
                ));
            }

            $items = $this->cosmeticItemRepository->findAvailableForLottery();
            if ($items === []) {
                throw new \RuntimeException('Pula nagród losowania jest obecnie pusta.');
            }

            $wonItem = $this->pickWeightedItem($items);
            $wonItemId = $wonItem->getId();
            if ($wonItemId === null) {
                throw new \RuntimeException('Wylosowany przedmiot nie posiada identyfikatora w bazie.');
            }

            $lockedUser->deductTokens($this->spinCost);

            $inventoryItem = $this->inventoryItemRepository->findOneByUserAndItem($userId, $wonItemId);
            if ($inventoryItem !== null) {
                $inventoryItem->incrementQuantity();
                $isDuplicate = true;
            } else {
                $inventoryItem = new InventoryItem($lockedUser, $wonItem);
                $this->entityManager->persist($inventoryItem);
                $isDuplicate = false;
            }

            return [
                'item' => [
                    'id' => $wonItemId,
                    'name' => $wonItem->getName(),
                    'type' => $wonItem->getType(),
                    'rarity' => $wonItem->getRarity(),
                    'asset_path' => $wonItem->getAssetPath(),
                ],
                'cost' => $this->spinCost,
                'token_balance' => $lockedUser->getTokenBalance(),
                'is_duplicate' => $isDuplicate,
                'quantity' => $inventoryItem->getQuantity(),
            ];
        });
    }

    public function getPoolWithProbabilities(): array
    {
        $items = $this->cosmeticItemRepository->findAvailableForLottery();
        if ($items === []) {
            return [];
        }

        $totalWeight = 0.0;
        foreach ($items as $item) {
            $totalWeight += $item->getDropWeight();
        }

        $pool = [];
        foreach ($items as $item) {
            $probability = $totalWeight > 0.0
                ? round(($item->getDropWeight() / $totalWeight) * 100, 2)
                : 0.0;

            $pool[] = [
                'id' => $item->getId(),
                'name' => $item->getName(),
                'type' => $item->getType(),
                'rarity' => $item->getRarity(),
                'asset_path' => $item->getAssetPath(),
                'drop_weight' => $item->getDropWeight(),
                'probability_percent' => $probability,
            ];
        }

        return $pool;
    }

    private function pickWeightedItem(array $items): CosmeticItem
    {
        $scaledWeights = [];
        $totalScaledWeight = 0;

        foreach ($items as $index => $item) {
            $scaled = max(1, (int) round($item->getDropWeight() * self::WEIGHT_SCALE));
            $scaledWeights[$index] = $scaled;
            $totalScaledWeight += $scaled;
        }

        $roll = random_int(1, $totalScaledWeight);
        $cumulative = 0;

        foreach ($items as $index => $item) {
            $cumulative += $scaledWeights[$index];
            if ($roll <= $cumulative) {
                return $item;
            }
        }

        return $items[array_key_last($items)];
    }
    public function tradeUpThemes(User $user, string $sourceRarity): array
    {
        $userId = $user->getId();
        if ($userId === null) {
            throw new \InvalidArgumentException('Użytkownik musi być zapisany w bazie danych.');
        }

        if (!in_array($sourceRarity, CosmeticItem::RARITIES, true)) {
            throw new \InvalidArgumentException(sprintf('Nieprawidłowa rzadkość: %s.', $sourceRarity));
        }

        $nextRarity = self::NEXT_RARITY_MAP[$sourceRarity] ?? null;
        if ($nextRarity === null) {
            throw new \DomainException('Nie można zrealizować kontraktu dla najwyższej rzadkości.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($userId, $sourceRarity, $nextRarity): array {
            $lockedUser = $this->entityManager->find(User::class, $userId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedUser === null) {
                throw new \RuntimeException('Nie znaleziono konta użytkownika.');
            }

            /** @var list<InventoryItem> $sourceEntries */
            $sourceEntries = $this->entityManager->createQueryBuilder()
                ->select('i', 'c')
                ->from(InventoryItem::class, 'i')
                ->innerJoin('i.cosmeticItem', 'c')
                ->andWhere('IDENTITY(i.user) = :userId')
                ->andWhere('c.type = :type')
                ->andWhere('c.rarity = :rarity')
                ->andWhere('i.quantity > 0')
                ->setParameter('userId', $userId)
                ->setParameter('type', CosmeticItem::TYPE_THEME)
                ->setParameter('rarity', $sourceRarity)
                ->orderBy('i.id', 'ASC')
                ->getQuery()
                ->getResult();

            $ownedCount = 0;
            foreach ($sourceEntries as $entry) {
                $ownedCount += $entry->getQuantity();
            }

            if ($ownedCount < self::CONTRACT_REQUIRED_COUNT) {
                throw new \DomainException(sprintf(
                    'Wymagane %d motywów rzadkości "%s" (posiadasz %d).',
                    self::CONTRACT_REQUIRED_COUNT,
                    $sourceRarity,
                    $ownedCount,
                ));
            }

            $remainingToDeduct = self::CONTRACT_REQUIRED_COUNT;
            foreach ($sourceEntries as $entry) {
                if ($remainingToDeduct <= 0) {
                    break;
                }

                $entryQty = $entry->getQuantity();
                $deduct = min($remainingToDeduct, $entryQty);
                $newQty = $entryQty - $deduct;

                if ($newQty === 0) {
                    $this->entityManager->remove($entry);
                } else {
                    $entry->setQuantity($newQty);
                }

                $remainingToDeduct -= $deduct;
            }

            /** @var list<CosmeticItem> $targetThemes */
            $targetThemes = $this->entityManager->createQueryBuilder()
                ->select('c')
                ->from(CosmeticItem::class, 'c')
                ->andWhere('c.type = :type')
                ->andWhere('c.rarity = :rarity')
                ->setParameter('type', CosmeticItem::TYPE_THEME)
                ->setParameter('rarity', $nextRarity)
                ->orderBy('c.id', 'ASC')
                ->getQuery()
                ->getResult();

            if ($targetThemes === []) {
                throw new \RuntimeException(sprintf(
                    'Brak zdefiniowanych motywów rzadkości "%s" w puli nagród.',
                    $nextRarity,
                ));
            }

            $rewardTheme = $this->pickWeightedItem($targetThemes);
            $rewardThemeId = $rewardTheme->getId();
            if ($rewardThemeId === null) {
                throw new \RuntimeException('Wylosowany motyw nie posiada identyfikatora w bazie.');
            }

            $rewardInventory = $this->inventoryItemRepository->findOneByUserAndItem($userId, $rewardThemeId);
            if ($rewardInventory !== null) {
                $rewardInventory->incrementQuantity();
                $isDuplicate = true;
            } else {
                $rewardInventory = new InventoryItem($lockedUser, $rewardTheme);
                $this->entityManager->persist($rewardInventory);
                $isDuplicate = false;
            }

            return [
                'item' => [
                    'id' => $rewardThemeId,
                    'name' => $rewardTheme->getName(),
                    'type' => $rewardTheme->getType(),
                    'rarity' => $rewardTheme->getRarity(),
                    'asset_path' => $rewardTheme->getAssetPath(),
                ],
                'consumed_rarity' => $sourceRarity,
                'consumed_count' => self::CONTRACT_REQUIRED_COUNT,
                'is_duplicate' => $isDuplicate,
                'quantity' => $rewardInventory->getQuantity(),
            ];
        });
    }

    public function getContractOverview(User $user): array
    {
        $userId = $user->getId();
        if ($userId === null) {
            throw new \InvalidArgumentException('Użytkownik musi być zapisany w bazie danych.');
        }

        $contracts = [];

        foreach (self::NEXT_RARITY_MAP as $sourceRarity => $targetRarity) {
            $sourceEntries = $this->findOwnedThemeEntries($userId, $sourceRarity);
            $ownedCount = 0;
            $sourceItems = [];

            foreach ($sourceEntries as $entry) {
                $cosmetic = $entry->getCosmeticItem();
                $qty = $entry->getQuantity();
                $ownedCount += $qty;
                $sourceItems[] = [
                    'id' => $cosmetic->getId(),
                    'name' => $cosmetic->getName(),
                    'rarity' => $cosmetic->getRarity(),
                    'asset_path' => $cosmetic->getAssetPath(),
                    'theme_slug' => $this->resolveThemeSlug($cosmetic->getAssetPath()),
                    'quantity' => $qty,
                    'is_active' => $entry->isActive(),
                ];
            }

            $targetThemes = $this->findTargetThemesByRarity($targetRarity);
            $totalWeight = 0.0;
            foreach ($targetThemes as $targetTheme) {
                $totalWeight += $targetTheme->getDropWeight();
            }

            $targetItems = [];
            foreach ($targetThemes as $targetTheme) {
                $probability = $totalWeight > 0.0
                    ? round(($targetTheme->getDropWeight() / $totalWeight) * 100, 2)
                    : round(100 / count($targetThemes), 2);

                $targetItems[] = [
                    'id' => $targetTheme->getId(),
                    'name' => $targetTheme->getName(),
                    'rarity' => $targetTheme->getRarity(),
                    'asset_path' => $targetTheme->getAssetPath(),
                    'theme_slug' => $this->resolveThemeSlug($targetTheme->getAssetPath()),
                    'probability_percent' => $probability,
                ];
            }

            $hasTargetPool = $targetItems !== [];

            $contracts[] = [
                'source_rarity' => $sourceRarity,
                'target_rarity' => $targetRarity,
                'required_count' => self::CONTRACT_REQUIRED_COUNT,
                'owned_count' => $ownedCount,
                'missing_count' => max(0, self::CONTRACT_REQUIRED_COUNT - $ownedCount),
                'progress_percent' => min(100, (int) round(($ownedCount / self::CONTRACT_REQUIRED_COUNT) * 100)),
                'has_target_pool' => $hasTargetPool,
                'can_execute' => $ownedCount >= self::CONTRACT_REQUIRED_COUNT && $hasTargetPool,
                'source_items' => $sourceItems,
                'target_items' => $targetItems,
            ];
        }

        return $contracts;
    }

    private function findOwnedThemeEntries(int $userId, string $rarity): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('i', 'c')
            ->from(InventoryItem::class, 'i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->andWhere('IDENTITY(i.user) = :userId')
            ->andWhere('c.type = :type')
            ->andWhere('c.rarity = :rarity')
            ->andWhere('i.quantity > 0')
            ->setParameter('userId', $userId)
            ->setParameter('type', CosmeticItem::TYPE_THEME)
            ->setParameter('rarity', $rarity)
            ->orderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function findTargetThemesByRarity(string $rarity): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(CosmeticItem::class, 'c')
            ->andWhere('c.type = :type')
            ->andWhere('c.rarity = :rarity')
            ->setParameter('type', CosmeticItem::TYPE_THEME)
            ->setParameter('rarity', $rarity)
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function resolveThemeSlug(string $assetPath): string
    {
        $slug = pathinfo($assetPath, PATHINFO_FILENAME);

        return $slug !== '' ? $slug : 'default';
    }
}
