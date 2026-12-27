<?php

declare(strict_types=1);

namespace Core;

/**
 * Pengirim HTTP Response PHP Native (HTML, JSON, Redirect, File Download, Error Page).
 */
final class Response
{
    public static function sendSecurityHeaders(?string $customCacheControl = null): void
    {
        if (headers_sent()) {
            return;
        }
        $req = Request::current();
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(self)');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'unsafe-inline' https://unpkg.com https://app.midtrans.com https://app.sandbox.midtrans.com https://api.midtrans.com https://api.sandbox.midtrans.com https://snap-assets.al-pc-id-b.cdn.gtflabs.io; "
            . "style-src 'self' 'unsafe-inline' https://fonts.bunny.net https://unpkg.com https://app.midtrans.com https://app.sandbox.midtrans.com; "
            . "font-src 'self' https://fonts.bunny.net data:; "
            . "img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://unpkg.com https://*.midtrans.com; "
            . "connect-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com https://api.midtrans.com https://api.sandbox.midtrans.com https://nominatim.openstreetmap.org; "
            . "frame-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com https://api.midtrans.com https://api.sandbox.midtrans.com; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"
        );
        if ($req->isSecure()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }

        if ($customCacheControl !== null) {
            header('Cache-Control: ' . $customCacheControl);
            return;
        }

        // Cegah caching browser/proxy untuk halaman sensitif tanpa memicu query DB saat error handler berjalan
        $path = $req->path();
        $hasAuthSession = session_status() === PHP_SESSION_ACTIVE && Session::get('auth_user_id') !== null;
        $isSensitive = $hasAuthSession
            || $req->isApi()
            || str_starts_with($path, '/login')
            || str_starts_with($path, '/register')
            || str_starts_with($path, '/lupa-sandi')
            || str_starts_with($path, '/reset-sandi')
            || str_starts_with($path, '/verifikasi-email')
            || str_starts_with($path, '/auth/')
            || str_starts_with($path, '/akun')
            || str_starts_with($path, '/admin')
            || str_starts_with($path, '/klien')
            || str_starts_with($path, '/kontraktor')
            || str_starts_with($path, '/proyek');
        if ($isSensitive) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
    }

    public static function html(string $html, int $status = 200): never
    {
        self::sendSecurityHeaders();
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');

        // Terjemahan HTML server-side tanpa delay jika locale != id
        $locale = Translator::locale();
        if ($locale !== 'id' && $status === 200) {
            $html = (new \App\Services\AutoTranslateService())->translateHtml($html, $locale);
        }

        echo $html;
        exit;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200, ?string $cacheControl = null): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        self::sendSecurityHeaders($cacheControl);
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $url, int $status = 302): never
    {
        self::sendSecurityHeaders();
        http_response_code($status);
        header('Location: ' . $url);
        exit;
    }

    public static function back(string $fallback = '/'): never
    {
        self::redirect(Request::current()->referer($fallback));
    }

    public static function download(string $filePath, ?string $downloadName = null, bool $inline = false): never
    {
        $realFile = $filePath !== '' ? realpath($filePath) : false;
        $storageBase = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app');
        if ($realFile === false || !is_file($realFile) || !is_readable($realFile)) {
            self::abort(404, 'Dokumen tidak ditemukan.');
        }
        if ($storageBase === false || !str_starts_with($realFile, $storageBase . DIRECTORY_SEPARATOR)) {
            self::abort(403, 'Akses dokumen tidak diizinkan.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        self::sendSecurityHeaders();

        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi !== false) {
                $res = finfo_file($fi, $realFile);
                finfo_close($fi);
                if (is_string($res)) {
                    $mime = strtolower(trim($res));
                }
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $res = @mime_content_type($realFile);
            if (is_string($res) && $res !== '') {
                $mime = strtolower(trim($res));
            }
        }
        if ($mime === '') {
            $extMap = [
                'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png', 'webp' => 'image/webp',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls' => 'application/vnd.ms-excel',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'doc' => 'application/msword',
            ];
            $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));
            $mime = $extMap[$ext] ?? 'application/octet-stream';
        }

        $safeInlineMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        $activeMimes = [
            'text/html',
            'application/xhtml+xml',
            'image/svg+xml',
            'text/javascript',
            'application/javascript',
            'application/x-javascript',
            'text/xml',
            'application/xml',
        ];

        $allowInline = $inline && in_array($mime, $safeInlineMimes, true);
        $disposition = $allowInline ? 'inline' : 'attachment';
        if (in_array($mime, $activeMimes, true)) {
            $mime = 'application/octet-stream';
            $disposition = 'attachment';
        }

        $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $downloadName ?: basename($realFile));
        if ($allowInline) {
            header("Content-Security-Policy: default-src 'none'; object-src 'self'; frame-ancestors 'self'");
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($realFile));
        header("Content-Disposition: {$disposition}; filename=\"{$safeName}\"");
        readfile($realFile);
        exit;
    }

    public static function abort(int $code, string $message = ''): never
    {
        $titles = [
            403 => 'Akses Ditolak (403)',
            404 => 'Halaman Tidak Ditemukan (404)',
            413 => 'Ukuran Unggahan Terlalu Besar (413)',
            419 => 'Sesi Kedaluwarsa (419)',
            422 => 'Data Tidak Valid (422)',
            429 => 'Terlalu Banyak Permintaan (429)',
            500 => 'Kesalahan Server (500)',
        ];
        $title = $titles[$code] ?? "Error {$code}";
        $msg = $message !== '' ? $message : match ($code) {
            403 => 'Anda tidak memiliki izin untuk mengakses halaman ini.',
            404 => 'Halaman atau data yang Anda cari tidak tersedia.',
            413 => 'Ukuran data atau berkas yang diunggah melebihi batas maksimal server.',
            419 => 'Token keamanan halaman telah kedaluwarsa. Silakan muat ulang dan coba lagi.',
            default => 'Terjadi kesalahan saat memproses permintaan Anda.',
        };

        if (Request::current()->expectsJson()) {
            self::json(['success' => false, 'message' => $msg], $code);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        self::sendSecurityHeaders();
        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');

        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeMsg = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
        $homeUrl = htmlspecialchars(url('/'), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$safeTitle} — MyTender</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#06080F;color:#F8FAFC;font-family:system-ui,-apple-system,sans-serif;padding:1.5rem}
.box{max-width:460px;width:100%;background:#0F172A;border:1px solid #1E293B;border-radius:16px;padding:2rem;text-align:center}
.code{font-size:3rem;font-weight:800;color:#F97316;line-height:1}
h1{font-size:1.25rem;margin:.75rem 0 .5rem}
p{color:#94A3B8;font-size:.92rem;line-height:1.55;margin:0 0 1.5rem}
a{display:inline-block;background:#F97316;color:#fff;text-decoration:none;font-weight:700;padding:.65rem 1.25rem;border-radius:10px;font-size:.9rem}
</style>
</head>
<body><div class="box"><div class="code">{$code}</div><h1>{$safeTitle}</h1><p>{$safeMsg}</p><a href="{$homeUrl}">Kembali ke Beranda</a></div></body>
</html>
HTML;
        exit;
    }
}
