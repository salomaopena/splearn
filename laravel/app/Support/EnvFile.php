<?php

namespace App\Support;

use Dotenv\Dotenv;

/** Reads and writes .env, keeping its comments and the keys that are not changed. */
class EnvFile
{
    public function __construct(private readonly string $path) {}

    /** @return array<string, ?string> */
    public function read(): array
    {
        return is_file($this->path) ? Dotenv::parse((string) file_get_contents($this->path)) : [];
    }

    /** @param array<string, string> $values */
    public function write(array $values): bool
    {
        $text = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        if (trim($text) === '') {
            $text = (string) @file_get_contents($this->path.'.example');
        }
        foreach ($values as $key => $value) {
            $line = $key.'="'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$', "\r" => '', "\n" => '\\n']).'"';
            $text = preg_replace_callback('/^'.preg_quote($key, '/').'[ \t]*=.*$/m', fn () => $line, $text, 1, $found);
            if (! $found) {
                $text = rtrim($text)."\n".$line."\n";
            }
        }

        $tmp = $this->path.'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $text, LOCK_EX) === false) {
            return @file_put_contents($this->path, $text, LOCK_EX) !== false;   // folder read-only, .env writable
        }
        @chmod($tmp, 0600);
        if (! @rename($tmp, $this->path)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /** Creates APP_KEY when there is none. Returns the key in use; it is not saved when the file cannot be written. */
    public function ensureKey(): string
    {
        $key = ($_SERVER['APP_KEY'] ?? '') ?: ($this->read()['APP_KEY'] ?? '');
        if (! $key) {
            $key = 'base64:'.base64_encode(random_bytes(32));
            $this->write(['APP_KEY' => $key]);
        }

        return $key;
    }
}
