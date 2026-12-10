<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CosmeticItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CosmeticItemRepository::class)]
#[ORM\Table(name: 'przedmiot_kosmetyczny')]
class CosmeticItem
{
    public const TYPE_THEME = 'motyw';
    public const TYPE_CHARACTER = 'postac';

    public const RARITY_COMMON = 'pospolity';
    public const RARITY_RARE = 'rzadki';
    public const RARITY_EPIC = 'epicki';
    public const RARITY_LEGENDARY = 'legendarny';

    public const TYPES = [
        self::TYPE_THEME,
        self::TYPE_CHARACTER,
    ];

    public const RARITIES = [
        self::RARITY_COMMON,
        self::RARITY_RARE,
        self::RARITY_EPIC,
        self::RARITY_LEGENDARY,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'nazwa', type: Types::STRING, length: 150)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(name: 'typ', type: Types::STRING, length: 30)]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = self::TYPE_THEME;

    #[ORM\Column(name: 'rzadkosc', type: Types::STRING, length: 30)]
    #[Assert\Choice(choices: self::RARITIES)]
    private string $rarity = self::RARITY_COMMON;

    #[ORM\Column(name: 'sciezka_zasobu', type: Types::STRING, length: 255)]
    #[Assert\NotBlank]
    private string $assetPath = '';

    #[ORM\Column(name: 'waga_losowania', type: Types::FLOAT)]
    #[Assert\PositiveOrZero]
    private float $dropWeight = 0.0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getRarity(): string
    {
        return $this->rarity;
    }

    public function setRarity(string $rarity): static
    {
        $this->rarity = $rarity;

        return $this;
    }

    public function getAssetPath(): string
    {
        return $this->assetPath;
    }

    public function setAssetPath(string $assetPath): static
    {
        $this->assetPath = $assetPath;

        return $this;
    }

    public function getDropWeight(): float
    {
        return $this->dropWeight;
    }

    public function setDropWeight(float $dropWeight): static
    {
        if ($dropWeight < 0.0) {
            throw new \InvalidArgumentException('Waga losowania nie może być ujemna.');
        }

        $this->dropWeight = $dropWeight;

        return $this;
    }
}
