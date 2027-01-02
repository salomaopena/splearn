<?php

namespace App\Console\Commands;

use App\Courses\CourseValidator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** What to run after editing a course, a translation, a theme or a plugin. It does not need the database. */
#[Signature('splearn:check')]
#[Description('Check the translations, courses, themes and plugin manifests')]
class Check extends Command
{
    private int $problems = 0;

    public function handle(): int
    {
        $this->translations(lang_path(), 'lang');
        foreach (array_keys(config('splearn.languages')) as $code) {
            if (! is_file(lang_path("$code.json"))) {
                $this->problem("lang/$code.json does not exist (languages in config/splearn.php)");
            }
        }
        $this->courses();
        $this->manifests('themes', 'theme.json');
        foreach ($this->manifests('plugins', 'plugin.json') as $id) {
            $this->translations(base_path("plugins/$id/lang"), "plugins/$id/lang", "$id.");
        }
        $this->problems ? $this->error("$this->problems problem(s).") : $this->info('All checks passed.');

        return $this->problems ? self::FAILURE : self::SUCCESS;
    }

    private function problem(string $text): void
    {
        $this->problems++;
        $this->line("  ✗ $text");
    }

    /** The same keys and the same :placeholders in every language. */
    private function translations(string $dir, string $label, string $prefix = ''): void
    {
        $sets = [];
        foreach (glob("$dir/*.json") ?: [] as $file) {
            $texts = json_decode((string) file_get_contents($file), true);
            if (! is_array($texts) || $texts !== array_filter($texts, 'is_string')) {
                $this->problem("$label/".basename($file).': it must be a JSON object of texts');

                continue;
            }
            $sets[basename($file, '.json')] = $texts;
        }
        $all = array_merge(...array_values($sets) ?: [[]]);
        $placeholders = function (string $text): array {
            preg_match_all('/:([a-z_]+)/', $text, $found);

            return array_unique($found[1]);
        };
        foreach ($sets as $code => $texts) {
            foreach (array_keys(array_diff_key($all, $texts)) as $key) {
                $this->problem("$label/$code.json: missing $key");
            }
            foreach ($texts as $key => $text) {
                if ($prefix !== '' && ! str_starts_with($key, $prefix)) {
                    $this->problem("$label/$code.json: $key must start with \"$prefix\"");
                }
                foreach ($sets as $other) {
                    if (isset($other[$key]) && $lost = array_diff($placeholders($other[$key]), $placeholders($text))) {
                        $this->problem("$label/$code.json: $key does not have :".implode(', :', $lost));
                    }
                }
            }
        }
    }

    private function courses(): void
    {
        $root = config('splearn.paths.courses');
        foreach (glob("$root/*/course.json") ?: [] as $file) {
            $slug = basename(dirname($file));
            $data = json_decode((string) file_get_contents($file), true);
            if ($errors = CourseValidator::errors($data, $slug)) {
                array_map(fn (string $e) => $this->problem("courses/$slug/course.json: $e"), $errors);

                continue;
            }
            foreach ($data['videos'] ?? [] as $id => $video) {
                foreach ([$video['src'] ?? null, $video['poster'] ?? null, ...array_values($video['captions'] ?? [])] as $path) {
                    // Large videos are kept out of git and may arrive later.
                    if (is_string($path) && ! preg_match('#^https?://|\.(mp4|webm)$#', $path) && ! is_file("$root/$slug/$path")) {
                        $this->problem("courses/$slug: videos.$id → $path not found");
                    }
                }
            }
        }
        if (! is_file("$root/".config('splearn.default_course').'/course.json')) {
            $this->problem('default_course in config/splearn.php is not a folder of courses/');
        }
    }

    /** @return list<string> ids of the folders with a readable manifest whose id matches */
    private function manifests(string $folder, string $name): array
    {
        $ids = [];
        foreach (glob(base_path("$folder/*/$name")) ?: [] as $file) {
            $id = basename(dirname($file));
            if ((json_decode((string) file_get_contents($file), true)['id'] ?? null) === $id) {
                $ids[] = $id;
            } else {
                $this->problem("$folder/$id/$name: it must be JSON with \"id\": \"$id\"");
            }
        }

        return $ids;
    }
}
