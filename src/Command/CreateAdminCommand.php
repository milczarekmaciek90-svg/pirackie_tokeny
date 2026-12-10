<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:user:create-admin',
    description: 'Tworzy konto administratora lub nadaje rolę ROLE_ADMIN istniejącemu użytkownikowi.',
)]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adres e-mail administratora')
            ->addArgument('password', InputArgument::OPTIONAL, 'Hasło (wymagane dla nowego konta, min. 8 znaków)')
            ->addArgument('username', InputArgument::OPTIONAL, 'Nazwa użytkownika', 'Admin');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $password = $input->getArgument('password');
        $username = trim((string) $input->getArgument('username'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Podaj poprawny adres e-mail.');

            return Command::INVALID;
        }

        $user = $this->userRepository->findOneBy(['email' => $email]);

        if ($user instanceof User) {
            $roles = $user->getRoles();
            $roles[] = User::ROLE_ADMIN;
            $user->setRoles($roles);

            if (is_string($password) && $password !== '') {
                if (mb_strlen($password) < 8) {
                    $io->error('Hasło musi mieć co najmniej 8 znaków.');

                    return Command::INVALID;
                }
                $user->setPassword($this->passwordHasher->hashPassword($user, $password));
            }

            $this->entityManager->flush();
            $io->success(sprintf('Nadano rolę ROLE_ADMIN użytkownikowi %s.', $email));

            return Command::SUCCESS;
        }

        if (!is_string($password) || mb_strlen($password) < 8) {
            $io->error('Dla nowego konta podaj hasło o długości co najmniej 8 znaków.');

            return Command::INVALID;
        }

        $user = (new User())
            ->setEmail($email)
            ->setUsername($username !== '' ? $username : 'Admin')
            ->setRoles([User::ROLE_ADMIN]);

        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(sprintf('Utworzono konto administratora: %s.', $email));

        return Command::SUCCESS;
    }
}
