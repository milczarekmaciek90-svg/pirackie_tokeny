<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CosmeticItem;

final class CosmeticVisualResolver
{
    private const DEFAULT_CHARACTER_NAME = 'Tung Tung Tung Sahur';
    private const DEFAULT_CHARACTER_SLUG = 'tung_sahur';

    private const DEFAULT_VISUALS = [
        'sun' => '/assets/characters/tung_sahur_sun.jpeg',
        'partly_cloudy' => '/assets/characters/tung_sahur_clouds.jpeg',
        'clouds' => '/assets/characters/tung_sahur_clouds.jpeg',
        'rain' => '/assets/characters/tung_sahur_rain.jpeg',
        'storm' => '/assets/characters/tung_sahur_storm.jpeg',
        'snow' => '/assets/characters/tung_sahur_snow.jpeg',
        'fog' => '/assets/characters/tung_sahur_fog.jpeg',
    ];

    private const CHARACTER_EXTENSIONS = ['jpeg'];

    public function __construct(
        private readonly string $projectDir,
    ) {
    }

    public function resolveCharacterVisuals(?CosmeticItem $character): array
    {
        if ($character === null || $character->getType() !== CosmeticItem::TYPE_CHARACTER) {
            return [
                'id' => null,
                'slug' => self::DEFAULT_CHARACTER_SLUG,
                'name' => self::DEFAULT_CHARACTER_NAME,
                'rarity' => CosmeticItem::RARITY_COMMON,
                'is_default' => true,
                'preview' => self::DEFAULT_VISUALS['sun'],
                'visuals' => self::DEFAULT_VISUALS,
            ];
        }

        $slug = pathinfo($character->getAssetPath(), PATHINFO_FILENAME);
        if ($slug === '') {
            $slug = self::DEFAULT_CHARACTER_SLUG;
        }

        $sun = $this->findCharacterStateFile($slug, ['sun']) ?? $this->fallbackAssetOrDefault($character, 'sun');
        $clouds = $this->findCharacterStateFile($slug, ['clouds', 'sun']) ?? $this->fallbackAssetOrDefault($character, 'clouds');
        $rain = $this->findCharacterStateFile($slug, ['rain', 'sun']) ?? $this->fallbackAssetOrDefault($character, 'rain');
        $storm = $this->findCharacterStateFile($slug, ['storm', 'rain', 'sun']) ?? $this->fallbackAssetOrDefault($character, 'storm');
        $snow = $this->findCharacterStateFile($slug, ['snow', 'sun']) ?? $this->fallbackAssetOrDefault($character, 'snow');
        $fog = $this->findCharacterStateFile($slug, ['fog', 'sun']) ?? $this->fallbackAssetOrDefault($character, 'fog');

        return [
            'id' => $character->getId(),
            'slug' => $slug,
            'name' => $character->getName(),
            'rarity' => $character->getRarity(),
            'is_default' => false,
            'preview' => $sun,
            'visuals' => [
                'sun' => $sun,
                'partly_cloudy' => $clouds,
                'clouds' => $clouds,
                'rain' => $rain,
                'storm' => $storm,
                'snow' => $snow,
                'fog' => $fog,
            ],
        ];
    }

    public function resolvePreviewUrl(CosmeticItem $item): ?string
    {
        if ($item->getType() !== CosmeticItem::TYPE_CHARACTER) {
            return null;
        }

        return $this->resolveCharacterVisuals($item)['preview'];
    }

    public function resolveThemeSlug(CosmeticItem $item): string
    {
        $slug = pathinfo($item->getAssetPath(), PATHINFO_FILENAME);

        return $slug !== '' ? $slug : 'default';
    }

    public function resolveValidatedThemeCssPath(?CosmeticItem $theme): ?string
    {
        if ($theme === null || $theme->getType() !== CosmeticItem::TYPE_THEME) {
            return null;
        }

        $path = $theme->getAssetPath();
        if (
            !str_starts_with($path, '/assets/themes/')
            || !str_ends_with($path, '.css')
            || str_contains($path, '..')
        ) {
            return null;
        }

        $fullPath = rtrim($this->projectDir, '/\\') . '/public' . $path;

        return is_file($fullPath) ? $path : null;
    }

    private function findCharacterStateFile(string $slug, array $stateCandidates): ?string
    {
        $publicDir = rtrim($this->projectDir, '/\\') . '/public';

        foreach ($stateCandidates as $state) {
            foreach (self::CHARACTER_EXTENSIONS as $ext) {
                $relative = sprintf('/assets/characters/%s_%s.%s', $slug, $state, $ext);
                if (is_file($publicDir . $relative)) {
                    return $relative;
                }
            }
        }

        return null;
    }

    private function fallbackAssetOrDefault(CosmeticItem $character, string $state): string
    {
        $assetPath = $character->getAssetPath();
        if ($assetPath !== '' && !str_contains($assetPath, '..')) {
            $fullPath = rtrim($this->projectDir, '/\\') . '/public' . $assetPath;
            if (is_file($fullPath)) {
                return $assetPath;
            }
        }

        return self::DEFAULT_VISUALS[$state] ?? self::DEFAULT_VISUALS['clouds'];
    }
}
