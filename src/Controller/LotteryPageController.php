<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InventoryItem;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Widok strony /lottery łączący się z backendowym API losowań Bartka (/api/lottery/pool i /api/lottery/spin).
 */
final class LotteryPageController extends AbstractController
{
    #[Route('/lottery', name: 'app_lottery_page', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
    ): Response {
        $inventory = $entityManager->createQueryBuilder()
            ->select('i', 'c')
            ->from(InventoryItem::class, 'i')
            ->innerJoin('i.cosmeticItem', 'c')
            ->andWhere('i.user = :user')
            ->setParameter('user', $user)
            ->orderBy('i.acquiredAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $this->render('lottery/index.html.twig', [
            'inventory' => $inventory,
        ]);
    }
}
