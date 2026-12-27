<?php
/**
 * Router khusus PHP built-in development server:
 *   php -S 127.0.0.1:8000 -t public bin/dev-router.php
 * Melayani aset statis dari /public secara langsung dan meneruskan rute lain
 * (termasuk /storage/* yang ditangani StorageController) ke public/index.php.
 */
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit('Forbidden');
}

$rawPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = str_replace('\\', '/', urldecode($rawPath));

$hasDotSegment = static function (string $path): bool {
    foreach (explode('/', ltrim($path, '/')) as $seg) {
        if ($seg !== '' && str_starts_with($seg, '.')) {
            return true;
        }
    }
    return false;
};

// 1. Layani file publik langsung dari /public (tolak dotfile, backslash traversal, dan skrip PHP)
$publicDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public';
$publicRoot = realpath($publicDir);
if (
    $uri !== '/'
    && !str_contains($uri, "\0")
    && !str_contains($uri, '..')
    && !$hasDotSegment($uri)
    && $publicRoot !== false
) {
    $publicFile = realpath($publicRoot . DIRECTORY_SEPARATOR . ltrim($uri, '/'));
    if (
        $publicFile !== false
        && str_starts_with($publicFile, $publicRoot . DIRECTORY_SEPARATOR)
        && is_file($publicFile)
        && strtolower(pathinfo($publicFile, PATHINFO_EXTENSION)) !== 'php'
    ) {
        return false;
    }
}

// 2. Seluruh rute dinamis (termasuk /storage/*) ditangani oleh front controller public/index.php
require $publicDir . DIRECTORY_SEPARATOR . 'index.php';
return true;
