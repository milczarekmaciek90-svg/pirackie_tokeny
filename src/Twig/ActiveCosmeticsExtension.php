<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\CosmeticItem;
use App\Entity\User;
use App\Service\CosmeticVisualResolver;
use App\Service\InventoryService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ActiveCosmeticsExtension extends AbstractExtension implements ResetInterface
{

    private array $cache = [];

    public function __construct(
        private readonly Security $security,
        private readonly InventoryService $inventoryService,
        private readonly CosmeticVisualResolver $cosmeticVisualResolver,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('active_theme', [$this, 'getActiveTheme']),
            new TwigFunction('active_theme_css_path', [$this, 'getActiveThemeCssPath']),
            new TwigFunction('active_character', [$this, 'getActiveCharacter']),
            new TwigFunction('active_character_visuals', [$this, 'getActiveCharacterVisuals']),
            new TwigFunction('cosmetic_preview_url', [$this, 'getCosmeticPreviewUrl']),
            new TwigFunction('cosmetic_theme_slug', [$this, 'getCosmeticThemeSlug']),
        ];
    }

    public function getActiveTheme(): ?CosmeticItem
    {
        return $this->resolveForCurrentUser()['theme'];
    }

    public function getActiveThemeCssPath(): ?string
    {
        return $this->cosmeticVisualResolver->resolveValidatedThemeCssPath($this->getActiveTheme());
    }

    public function getActiveCharacter(): ?CosmeticItem
    {
        return $this->resolveForCurrentUser()['character'];
    }

    public function getActiveCharacterVisuals(): array
    {
        return $this->cosmeticVisualResolver->resolveCharacterVisuals($this->getActiveCharacter());
    }

    public function getCosmeticPreviewUrl(CosmeticItem $item): ?string
    {
        return $this->cosmeticVisualResolver->resolvePreviewUrl($item);
    }

    public function getCosmeticThemeSlug(CosmeticItem $item): string
    {
        return $this->cosmeticVisualResolver->resolveThemeSlug($item);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function resolveForCurrentUser(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return ['theme' => null, 'character' => null];
        }

        $userId = $user->getId();
        if ($userId === null) {
            return ['theme' => null, 'character' => null];
        }

        if (!isset($this->cache[$userId])) {
            $this->cache[$userId] = $this->inventoryService->getActiveCosmetics($user);
        }

        return $this->cache[$userId];
    }
}
