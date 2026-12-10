<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InventoryItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InventoryItemRepository::class)]
#[ORM\Table(name: 'ekwipunek')]
#[ORM\UniqueConstraint(
    name: 'uniq_ekwipunek_uzytkownik_przedmiot',
    columns: ['uzytkownik_id', 'przedmiot_id'],
)]
class InventoryItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'uzytkownik_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: CosmeticItem::class)]
    #[ORM\JoinColumn(name: 'przedmiot_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CosmeticItem $cosmeticItem;

    #[ORM\Column(name: 'ilosc', type: Types::INTEGER, options: ['default' => 1])]
    private int $quantity = 1;

    #[ORM\Column(name: 'czy_aktywny', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isActive = false;

    #[ORM\Column(name: 'zdobyto_dnia', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $acquiredAt;

    public function __construct(
        User $user,
        CosmeticItem $cosmeticItem,
        int $quantity = 1,
        bool $isActive = false,
        ?\DateTimeImmutable $acquiredAt = null,
    ) {
        $this->user = $user;
        $this->cosmeticItem = $cosmeticItem;
        $this->setQuantity($quantity);
        $this->isActive = $isActive;
        $this->acquiredAt = $acquiredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCosmeticItem(): CosmeticItem
    {
        return $this->cosmeticItem;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        if ($quantity < 0) {
            throw new \InvalidArgumentException('Ilość przedmiotu w ekwipunku nie może być ujemna.');
        }

        $this->quantity = $quantity;

        return $this;
    }

    public function incrementQuantity(int $by = 1): static
    {
        if ($by <= 0) {
            throw new \InvalidArgumentException('Przyrost ilości musi być dodatni.');
        }

        $this->quantity += $by;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getAcquiredAt(): \DateTimeImmutable
    {
        return $this->acquiredAt;
    }

    public function setAcquiredAt(\DateTimeImmutable $acquiredAt): static
    {
        $this->acquiredAt = $acquiredAt;

        return $this;
    }
}
