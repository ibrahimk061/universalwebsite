<?php

namespace App\Domain\Appearance\Services;

use JsonException;
use RuntimeException;

/**
 * Installed themes (docs/THEME_SYSTEM.md §1). Themes are code reviewed in
 * Git, never uploaded: each is resources/themes/<id>/theme.json, and the
 * storefront has a matching frontend/themes/<id> package with the same id.
 */
final class ThemeRegistry
{
    /** Fonts the Design page offers (self-hosted by the storefront; Bengali-capable marked). */
    public const FONTS = [
        'Nunito' => 'Nunito',
        'Inter' => 'Inter',
        'Poppins' => 'Poppins',
        'Lora' => 'Lora (serif)',
        'Merriweather' => 'Merriweather (serif)',
        'Hind Siliguri' => 'Hind Siliguri (Bengali)',
        'Noto Sans Bengali' => 'Noto Sans Bengali (Bengali)',
    ];

    public const RADII = ['none' => 'Square', 'small' => 'Slightly rounded', 'rounded' => 'Rounded', 'pill' => 'Very rounded'];

    public const BUTTON_STYLES = ['solid' => 'Solid', 'outline' => 'Outline', 'soft' => 'Soft tint'];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $themes = null;

    public function __construct(private readonly ?string $path = null) {}

    /**
     * @return array<string, array<string, mixed>> id => manifest
     */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }
        $themes = [];
        foreach (glob(($this->path ?? resource_path('themes')).'/*/theme.json') ?: [] as $file) {
            try {
                $manifest = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new RuntimeException("Invalid theme manifest {$file}: {$e->getMessage()}", previous: $e);
            }
            if (! is_array($manifest) || ! isset($manifest['id'], $manifest['name'], $manifest['default_design'])
                || basename(dirname($file)) !== $manifest['id']) {
                throw new RuntimeException("Theme manifest {$file} needs id (matching its folder), name and default_design.");
            }
            $themes[$manifest['id']] = $manifest;
        }
        ksort($themes);

        return $this->themes = $themes;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    public function defaultId(): string
    {
        $configured = (string) config('store.default_theme', 'baby');

        return $this->find($configured) !== null ? $configured : (string) array_key_first($this->all());
    }

    /**
     * @return array<string, string> value => label, for one of header_styles, menu_styles, product_card_styles, footer_styles
     */
    public function options(string $themeId, string $key): array
    {
        $values = $this->find($themeId)[$key] ?? [];
        $options = [];
        foreach (is_array($values) ? $values : [] as $value) {
            $options[(string) $value] = ucfirst(str_replace('-', ' ', (string) $value));
        }

        return $options;
    }
}
