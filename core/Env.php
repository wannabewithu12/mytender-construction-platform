<?php

declare(strict_types=1);

namespace Core;

/**
 * Parser file .env PHP Native (memprioritaskan environment OS/server di atas file .env).
 */
final class Env
{
    /** @var array<string, string> */
    private static array $vars = [];

    public static function load(string $filePath): void
    {
        if (!is_file($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));

            $isSingleQuoted = false;
            if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
                $quote = $val[0];
                $isSingleQuoted = ($quote === "'");
                $endPos = strpos($val, $quote, 1);
                if ($endPos !== false) {
                    $val = substr($val, 1, $endPos - 1);
                } else {
                    $val = substr($val, 1);
                }
            } else {
                // Hapus komentar inline (# ...) pada nilai unquoted
                $val = trim((string) preg_replace('/\s+#.*$/', '', $val));
            }

            // Interpolasi sederhana ${VAR} (lewati pada single-quoted string)
            if (!$isSingleQuoted) {
                $val = preg_replace_callback('/\$\{([A-Z0-9_]+)\}/', static function (array $m): string {
                    $osVal = getenv($m[1]);
                    if ($osVal !== false) {
                        return (string) $osVal;
                    }
                    return self::$vars[$m[1]] ?? '';
                }, $val) ?? $val;
            }

            self::$vars[$key] = $val;
            if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
                $_ENV[$key] = $val;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        // Prioritaskan environment OS/Docker/Apache dibanding file .env
        $osVal = getenv($key);
        if ($osVal !== false && $osVal !== '') {
            $val = $osVal;
        } elseif (array_key_exists($key, $_ENV) && $_ENV[$key] !== '' && $_ENV[$key] !== null) {
            $val = $_ENV[$key];
        } else {
            $val = self::$vars[$key] ?? null;
        }

        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        $lower = strtolower((string) $val);
        return match ($lower) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            default            => $val,
        };
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $val = self::get($key, $default);
        if (is_bool($val)) {
            return $val;
        }
        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function float(string $key, float $default = 0.0): float
    {
        return (float) self::get($key, $default);
    }
}
