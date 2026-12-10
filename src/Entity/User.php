<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'uzytkownik')]
#[UniqueEntity(fields: ['email'], message: 'Konto z podanym adresem e-mail już istnieje.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_ADMIN = 'ROLE_ADMIN';

    public const SUPPORTED_LANGUAGES = ['pl', 'en', 'uk'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180, unique: true)]
    #[Assert\NotBlank(message: 'Adres e-mail jest wymagany.')]
    #[Assert\Email(message: 'Podaj poprawny adres e-mail.')]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(name: 'nazwa_uzytkownika', type: Types::STRING, length: 100)]
    #[Assert\NotBlank(message: 'Nazwa użytkownika jest wymagana.')]
    #[Assert\Length(min: 3, max: 100)]
    private string $username = '';

    #[ORM\Column(name: 'haslo_hash', type: Types::STRING, length: 255)]
    private string $password = '';

    #[ORM\Column(name: 'role', type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column(name: 'saldo_tokenow', type: Types::INTEGER, options: ['default' => 0])]
    private int $tokenBalance = 0;

    #[ORM\Column(name: 'ostatni_bonus_dzienny', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastDailyRewardDate = null;

    #[ORM\Column(name: 'preferowany_jezyk', type: Types::STRING, length: 5, options: ['default' => 'pl'])]
    #[Assert\Choice(choices: self::SUPPORTED_LANGUAGES)]
    private string $preferredLanguage = 'pl';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = trim($username);

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $passwordHash): static
    {
        $this->password = $passwordHash;

        return $this;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = self::ROLE_USER;

        return array_values(array_unique($roles));
    }

    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_unique($roles));

        return $this;
    }

    public function getTokenBalance(): int
    {
        return $this->tokenBalance;
    }

    public function setTokenBalance(int $tokenBalance): static
    {
        if ($tokenBalance < 0) {
            throw new \InvalidArgumentException('Saldo tokenów nie może być ujemne.');
        }

        $this->tokenBalance = $tokenBalance;

        return $this;
    }

    public function addTokens(int $amount): static
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Liczba dodawanych tokenów musi być dodatnia.');
        }

        $this->tokenBalance += $amount;

        return $this;
    }

    public function deductTokens(int $amount): static
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Liczba odejmowanych tokenów musi być dodatnia.');
        }

        if ($this->tokenBalance < $amount) {
            throw new \DomainException('Niewystarczająca liczba tokenów na koncie.');
        }

        $this->tokenBalance -= $amount;

        return $this;
    }

    public function getLastDailyRewardDate(): ?\DateTimeImmutable
    {
        return $this->lastDailyRewardDate;
    }

    public function setLastDailyRewardDate(?\DateTimeImmutable $lastDailyRewardDate): static
    {
        $this->lastDailyRewardDate = $lastDailyRewardDate;

        return $this;
    }

    public function hasReceivedDailyRewardOn(\DateTimeImmutable $date): bool
    {
        if ($this->lastDailyRewardDate === null) {
            return false;
        }

        return $this->lastDailyRewardDate->format('Y-m-d') === $date->format('Y-m-d');
    }

    public function getPreferredLanguage(): string
    {
        return $this->preferredLanguage;
    }

    public function setPreferredLanguage(string $preferredLanguage): static
    {
        $this->preferredLanguage = $preferredLanguage;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }
}
