<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class DailyTokenRewardService
{
    public const DEFAULT_DAILY_REWARD = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly int $dailyRewardAmount = self::DEFAULT_DAILY_REWARD,
    ) {
        if ($dailyRewardAmount <= 0) {
            throw new \InvalidArgumentException('Dzienna nagroda tokenów musi być dodatnia.');
        }
    }

    public function grantIfEligible(User $user, ?\DateTimeImmutable $now = null): bool
    {
        $userId = $user->getId();
        if ($userId === null) {
            return false;
        }

        $today = ($now ?? new \DateTimeImmutable('today'))->setTime(0, 0);

        return $this->entityManager->wrapInTransaction(function () use ($userId, $today): bool {
            $lockedUser = $this->entityManager->find(User::class, $userId, LockMode::PESSIMISTIC_WRITE);
            if ($lockedUser === null || $lockedUser->hasReceivedDailyRewardOn($today)) {
                return false;
            }

            $lockedUser->addTokens($this->dailyRewardAmount);
            $lockedUser->setLastDailyRewardDate($today);

            return true;
        });
    }

    #[AsEventListener(event: LoginSuccessEvent::class)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $authenticatedUser = $event->getUser();
        if (!$authenticatedUser instanceof User) {
            return;
        }

        if (!$this->grantIfEligible($authenticatedUser)) {
            return;
        }

        $request = $event->getRequest();
        if ($request->hasSession()) {
            $session = $request->getSession();
            if ($session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add(
                    'success',
                    sprintf('Otrzymano dzienny bonus za logowanie: +%d tokenów!', $this->dailyRewardAmount),
                );
            }
        }
    }
}
