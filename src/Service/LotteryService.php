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
}
