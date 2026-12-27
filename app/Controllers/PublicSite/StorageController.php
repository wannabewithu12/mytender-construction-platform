<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use Core\Request;
use Core\Response;

/**
 * Menyajikan file unggahan publik (/storage/...) secara aman dari storage/app/public
 * tanpa memerlukan symlink public/storage yang rentan eksekusi skrip di Apache/Nginx.
 */
final class StorageController
{
    public function serve(Request $request, string $path = ''): never
    {
        $normalized = str_replace('\\', '/', ltrim($path, '/'));
        if ($normalized === '' || str_contains($normalized, "\0") || str_contains($normalized, '..')) {
            Response::abort(404, 'Berkas tidak ditemukan.');
        }

        // Tolak segmen berawal titik (dotfile seperti .htaccess, .gitignore, .env)
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                Response::abort(404, 'Berkas tidak ditemukan.');
            }
        }

        $storageRoot = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public');
        if ($storageRoot === false) {
            Response::abort(404, 'Berkas tidak ditemukan.');
        }

        $target = realpath($storageRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized));
        if (
            $target === false
            || !str_starts_with($target, $storageRoot . DIRECTORY_SEPARATOR)
            || !is_file($target)
        ) {
            Response::abort(404, 'Berkas tidak ditemukan.');
        }

        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $allowedPublicExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowedPublicExt, true)) {
            Response::abort(404, 'Berkas tidak ditemukan.');
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $res = finfo_file($fi, $target);
                finfo_close($fi);
                if (is_string($res)) {
                    $mime = strtolower(trim($res));
                }
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $res = @mime_content_type($target);
            if (is_string($res)) {
                $mime = strtolower(trim($res));
            }
        }
        if ($mime === '') {
            $imgInfo = @getimagesize($target);
            if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
                $mime = strtolower(trim((string) $imgInfo['mime']));
            }
        }
        $allowedInlineMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedInlineMimes, true)) {
            Response::abort(404, 'Berkas tidak ditemukan.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
        header('Cache-Control: public, max-age=86400');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($target));
        readfile($target);
        exit;
    }
}
