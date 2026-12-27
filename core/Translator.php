<?php

declare(strict_types=1);

namespace Core;

/**
 * Manajemen multi-bahasa (id, en, ja, zh) berbasis file lang/{locale}/ui.php.
 */
final class Translator
{
    private static string $locale = 'id';
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];

    public static function init(): void
    {
        $supported = config('app.supported_locales', ['id', 'en', 'ja', 'zh']);
        $sessionActive = session_status() === PHP_SESSION_ACTIVE;
        $cookieLoc = isset($_COOKIE['mytender_locale']) ? strtolower((string) $_COOKIE['mytender_locale']) : '';
        $sessionLoc = $sessionActive ? strtolower((string) Session::get('locale', '')) : '';
        if ($cookieLoc !== '' && in_array($cookieLoc, $supported, true)) {
            self::$locale = $cookieLoc;
            if ($sessionActive && $sessionLoc !== $cookieLoc) {
                Session::put('locale', $cookieLoc);
            }
        } elseif ($sessionLoc !== '' && in_array($sessionLoc, $supported, true)) {
            self::$locale = $sessionLoc;
        } else {
            $def = strtolower((string) config('app.locale', 'id'));
            self::$locale = in_array($def, $supported, true) ? $def : 'id';
        }
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function setLocale(string $locale): void
    {
        $supported = config('app.supported_locales', ['id', 'en', 'ja', 'zh']);
        if (!in_array($locale, $supported, true)) {
            $locale = 'id';
        }
        self::$locale = $locale;
        Session::put('locale', $locale);
        setcookie('mytender_locale', $locale, [
            'expires'  => time() + (86400 * 365),
            'path'     => '/',
            'secure'   => Request::current()->isSecure(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @param array<string, mixed> $replace
     */
    public static function get(string $key, array $replace = [], ?string $fallback = null): string
    {
        $parts = explode('.', $key);
        $file = array_shift($parts);
        if (!$file) {
            return $fallback ?? $key;
        }

        $val = self::lookup(self::$locale, $file, $parts);
        if ($val === null && self::$locale !== 'id') {
            $val = self::lookup('id', $file, $parts);
        }
        if (!is_string($val)) {
            return $fallback ?? $key;
        }
        foreach ($replace as $k => $v) {
            $val = str_replace(':' . $k, (string) $v, $val);
        }
        return $val;
    }

    /**
     * @param array<int, string> $keys
     */
    private static function lookup(string $locale, string $file, array $keys): mixed
    {
        $cacheKey = "{$locale}.{$file}";
        if (!isset(self::$cache[$cacheKey])) {
            $path = BASE_PATH . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $locale . DIRECTORY_SEPARATOR . $file . '.php';
            self::$cache[$cacheKey] = is_file($path) ? (array) require $path : [];
        }
        $cur = self::$cache[$cacheKey];
        foreach ($keys as $k) {
            if (!is_array($cur) || !array_key_exists($k, $cur)) {
                return null;
            }
            $cur = $cur[$k];
        }
        return $cur;
    }
}
