<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The visual theme in use: the one chosen by the administrator, or the default. A theme is a folder with theme.json
 * and CSS (docs/THEMES.md). Themes that need a licence wait for the licence module (stage 4) and fall back to the default.
 */
class Theme
{
    private const FILE_RE = '#^(?!.*\.\.)[A-Za-z0-9_\-/.]+\.(css|svg|png|webp|ico)$#';

    /** @param array<string, mixed> $data */
    private function __construct(public readonly string $id, private readonly array $data) {}

    public static function active(): ?self
    {
        foreach (array_unique([self::chosen(), config('splearn.default_theme')]) as $id) {
            if ($theme = self::find($id)) {
                return $theme;
            }
        }

        return null;
    }

    private static function chosen(): string
    {
        if (! config('splearn.installed') && ! config('splearn.db_configured')) {
            return config('splearn.default_theme');
        }
        try {
            return (string) (DB::table('settings')->where('name', 'theme')->value('value') ?: config('splearn.default_theme'));
        } catch (QueryException) {
            return config('splearn.default_theme');
        }
    }

    private static function find(string $id): ?self
    {
        if (! preg_match('/^[a-z][a-z0-9-]{1,39}$/', $id)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents(config('splearn.paths.themes')."/$id/theme.json"), true);
        $core = config('splearn.version');
        $needs = $data['requires']['core'] ?? '99.0.0';
        $fits = strtok($core, '.') === strtok($needs, '.') && version_compare($core, $needs, '>=');

        return is_array($data) && ($data['edition'] ?? '') === 'community' && $fits ? new self($id, $data) : null;
    }

    public function scheme(): string
    {
        return ($this->data['default_scheme'] ?? '') === 'light' ? 'light' : 'dark';
    }

    public function color(): string
    {
        $color = (string) ($this->data['theme_color'] ?? '');

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : '#0B1120';
    }

    /** @return list<string> */
    public function fonts(): array
    {
        return array_values(array_filter((array) ($this->data['fonts'] ?? []), fn ($f) => is_string($f) && preg_match('#^https://fonts\.(googleapis\.com|bunny\.net)/#', $f)));
    }

    /** @return list<string> */
    public function styles(): array
    {
        return array_values(array_filter(array_map($this->file(...), (array) ($this->data['styles'] ?? []))));
    }

    /** Address of a file named in theme.json ("logo", "logo_dark", "favicon"), or null. */
    public function asset(string $field): ?string
    {
        return $this->file($this->data[$field] ?? null);
    }

    private function file(mixed $path): ?string
    {
        if (! is_string($path) || ! preg_match(self::FILE_RE, $path)) {
            return null;
        }

        return url("themes/$this->id/$path").'?v='.@filemtime(config('splearn.paths.themes')."/$this->id/$path");
    }
}
