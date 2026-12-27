<?php

declare(strict_types=1);

namespace Core;

/**
 * PSR-4 Autoloader PHP Native tanpa Composer/vendor.
 */
final class Autoloader
{
    public static function register(string $basePath): void
    {
        $prefixes = [
            'Core\\' => $basePath . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR,
            'App\\'  => $basePath . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR,
        ];

        spl_autoload_register(static function (string $class) use ($prefixes): void {
            foreach ($prefixes as $prefix => $dir) {
                $len = strlen($prefix);
                if (strncmp($prefix, $class, $len) !== 0) {
                    continue;
                }
                $relative = substr($class, $len);
                $file = $dir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        });
    }
}
