<?php

declare(strict_types=1);

use Core\Auth;
use Core\Database;
use Core\Env;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;
use Core\Translator;
use Core\View;

/** @var array<string, mixed>|null $__APP_CONFIG */
$GLOBALS['__APP_CONFIG'] = null;

function config(string $key, mixed $default = null): mixed
{
    if ($GLOBALS['__APP_CONFIG'] === null) {
        $GLOBALS['__APP_CONFIG'] = require BASE_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
    }
    $cur = $GLOBALS['__APP_CONFIG'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($cur) || !array_key_exists($part, $cur)) {
            return $default;
        }
        $cur = $cur[$part];
    }
    return $cur;
}

function env_val(string $key, mixed $default = null): mixed
{
    return Env::get($key, $default);
}

function db(): Database
{
    return Database::getInstance();
}

function request(): Request
{
    return Request::current();
}

function auth_user(): ?array
{
    return Auth::user();
}

function auth_check(): bool
{
    return Auth::check();
}

function now_str(int $offsetSeconds = 0): string
{
    return date('Y-m-d H:i:s', time() + $offsetSeconds);
}

function today_str(int $offsetDays = 0): string
{
    return date('Y-m-d', strtotime(($offsetDays >= 0 ? "+{$offsetDays}" : (string) $offsetDays) . ' days'));
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    $path = '/' . ltrim($path, '/');
    return $path;
}

function full_url(string $path = '/'): string
{
    $base = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base . '/') : ($base . '/' . $cleanPath);
}

function asset(string $path): string
{
    $rel = ltrim($path, '/');
    $full = BASE_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $v = is_file($full) ? '?v=' . filemtime($full) : '';
    return '/' . $rel . $v;
}

function storage_url(?string $path): string
{
    if (!$path) {
        return '';
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    return '/storage/' . ltrim($path, '/');
}

function route(string $name, mixed $params = []): string
{
    return Router::getInstance()->url($name, $params);
}

function route_is(string ...$patterns): bool
{
    $cur = Router::getInstance()->currentName();
    foreach ($patterns as $pat) {
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pat, '#')) . '$#';
        if (preg_match($regex, $cur)) {
            return true;
        }
    }
    return false;
}

function view(string $template, array $data = []): string
{
    return View::render($template, $data);
}

function redirect(string $url, ?string $flashKey = null, ?string $flashMsg = null): never
{
    if ($flashKey !== null && $flashMsg !== null) {
        Session::flash($flashKey, $flashMsg);
    }
    Response::redirect($url);
}

function back(?string $flashKey = null, ?string $flashMsg = null): never
{
    if ($flashKey !== null && $flashMsg !== null) {
        Session::flash($flashKey, $flashMsg);
    }
    Response::back('/');
}

function json_response(array $data, int $status = 200, ?string $cacheControl = null): never
{
    Response::json($data, $status, $cacheControl);
}

function abort_http(int $code, string $message = ''): never
{
    Response::abort($code, $message);
}

function csrf_token(): string
{
    return Session::csrfToken();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Session::csrfToken()) . '">';
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
}

function old(string $key, mixed $default = ''): mixed
{
    return Session::old($key, $default);
}

function error_msg(string $field): ?string
{
    $errs = Session::errors();
    return $errs[$field] ?? null;
}

function has_error(string $field): bool
{
    return error_msg($field) !== null;
}

function first_error(): ?string
{
    $errs = Session::errors();
    if (empty($errs)) {
        $errs = Session::peekNextErrors();
    }
    if (empty($errs)) {
        return null;
    }
    return reset($errs) ?: null;
}

function __(string $key, array $replace = []): string
{
    return Translator::get($key, $replace);
}

function rupiah(mixed $amount): string
{
    $n = (float) ($amount ?? 0);
    $prefix = $n < 0 ? '-Rp ' : 'Rp ';
    return $prefix . number_format(abs($n), 0, ',', '.');
}

function rupiah_short(mixed $amount): string
{
    $n = (float) ($amount ?? 0);
    $sign = $n < 0 ? '-' : '';
    $abs = abs($n);
    if ($abs >= 1_000_000_000) {
        return $sign . 'Rp ' . number_format($abs / 1_000_000_000, 1, ',', '.') . ' M';
    }
    if ($abs >= 1_000_000) {
        return $sign . 'Rp ' . number_format($abs / 1_000_000, 1, ',', '.') . ' Jt';
    }
    return $sign . 'Rp ' . number_format($abs, 0, ',', '.');
}

function tgl(?string $dateStr, bool $withTime = false): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return '-';
    }
    $months = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $d = date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? ($d . ' ' . date('H:i', $ts)) : $d;
}

function time_ago(?string $dateStr): string
{
    if (!$dateStr) {
        return 'Baru saja';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return '-';
    }
    $diff = time() - $ts;
    if ($diff < 0) {
        return tgl($dateStr);
    }
    if ($diff < 60) {
        return 'Baru saja';
    }
    if ($diff < 3600) {
        return (int) floor($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return (int) floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 2592000) {
        return (int) floor($diff / 86400) . ' hari lalu';
    }
    return tgl($dateStr);
}

function slugify(string $text): string
{
    $s = strtolower(trim($text));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? 'item';
    return trim($s, '-') ?: 'item';
}

function normalize_phone_id(?string $phone): ?string
{
    if ($phone === null) {
        return null;
    }
    $clean = trim((string) preg_replace('/[\s\-()]+/', '', $phone));
    if ($clean === '') {
        return null;
    }
    if (str_starts_with($clean, '+62')) {
        $clean = '62' . substr($clean, 3);
    } elseif (str_starts_with($clean, '0')) {
        $clean = '62' . substr($clean, 1);
    }
    return $clean;
}

function hash_password(string $plain): string
{
    $cost = max(10, min(14, \Core\Env::int('BCRYPT_ROUNDS', 12)));
    return password_hash($plain, PASSWORD_BCRYPT, ['cost' => $cost]);
}

function rand_alnum(int $len = 4): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

function uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function str_limit(string $text, int $limit = 100, string $end = '...'): string
{
    if (mb_strlen($text) <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $limit)) . $end;
}

function log_app(string $level, string $message): void
{
    $dir = BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $file = $dir . DIRECTORY_SEPARATOR . 'mytender-' . date('Y-m-d') . '.log';
    $line = '[' . now_str() . '] [' . strtoupper($level) . '] ' . $message . PHP_EOL;
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}

function store_uploaded_file(array $file, string $subDir, bool $public = false): array
{
    if (str_contains($subDir, '..') || str_contains($subDir, "\0")) {
        throw new \RuntimeException('Direktori unggahan tidak valid.');
    }
    $cleanSubDir = trim((string) preg_replace('/[^a-zA-Z0-9_\-\/]/', '', str_replace('\\', '/', $subDir)), '/');
    $base = $public
        ? BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public'
        : BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private';
    $targetDir = $cleanSubDir !== ''
        ? $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanSubDir)
        : $base;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
        throw new \RuntimeException('Gagal membuat direktori penyimpanan.');
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = $public
        ? ['jpg', 'jpeg', 'png', 'webp']
        : ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'docx', 'doc'];
    if ($ext === '' || !in_array($ext, $allowedExts, true)) {
        throw new \RuntimeException('Ekstensi berkas unggahan tidak diizinkan.');
    }

    $safeBase = slugify(pathinfo((string) ($file['name'] ?? 'file'), PATHINFO_FILENAME));
    $filename = substr($safeBase, 0, 40) . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $absPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    $tmp = (string) ($file['tmp_name'] ?? '');
    if (is_uploaded_file($tmp)) {
        if (!move_uploaded_file($tmp, $absPath)) {
            throw new \RuntimeException('Gagal menyimpan file unggahan.');
        }
    } elseif (PHP_SAPI === 'cli' && is_file($tmp)) {
        if (!copy($tmp, $absPath)) {
            throw new \RuntimeException('Gagal menyimpan file unggahan.');
        }
    } else {
        throw new \RuntimeException('Berkas unggahan tidak valid.');
    }

    // Re-encode gambar lewat GD untuk menghapus metadata EXIF/GPS & menetralkan polyglot
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $gdSupportedForExt = false;
        $reencoded = false;
        if (($ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
            $gdSupportedForExt = true;
            $img = @imagecreatefromjpeg($absPath);
            if ($img !== false) {
                $reencoded = @imagejpeg($img, $absPath, 88);
                imagedestroy($img);
            }
        } elseif ($ext === 'png' && function_exists('imagecreatefrompng') && function_exists('imagepng')) {
            $gdSupportedForExt = true;
            $img = @imagecreatefrompng($absPath);
            if ($img !== false) {
                @imagealphablending($img, false);
                @imagesavealpha($img, true);
                $reencoded = @imagepng($img, $absPath, 6);
                imagedestroy($img);
            }
        } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
            $gdSupportedForExt = true;
            $img = @imagecreatefromwebp($absPath);
            if ($img !== false) {
                @imagealphablending($img, false);
                @imagesavealpha($img, true);
                $reencoded = @imagewebp($img, $absPath, 88);
                imagedestroy($img);
            }
        }
        if ($gdSupportedForExt && $reencoded === false) {
            @unlink($absPath);
            throw new \RuntimeException('Berkas gambar rusak atau tidak dapat diproses secara aman.');
        }
    }

    // Deteksi MIME murni via finfo (tidak mempercayai header $_FILES['type'])
    $detectedMime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi !== false) {
            $res = finfo_file($fi, $absPath);
            finfo_close($fi);
            if (is_string($res) && $res !== '') {
                $detectedMime = strtolower(trim($res));
            }
        }
    }

    return [
        'path'          => ($cleanSubDir !== '' ? $cleanSubDir . '/' : '') . $filename,
        'abs_path'      => $absPath,
        'original_name' => (string) ($file['name'] ?? $filename),
        'mime_type'     => $detectedMime,
        'size_bytes'    => (int) filesize($absPath),
        'checksum'      => hash_file('sha256', $absPath) ?: null,
    ];
}

function private_file_path(string $relativePath): string
{
    if ($relativePath === '' || str_contains($relativePath, "\0")) {
        return '';
    }
    $normalized = str_replace('\\', '/', ltrim($relativePath, '/\\'));
    foreach (explode('/', $normalized) as $seg) {
        if ($seg === '..') {
            return '';
        }
    }
    $baseReal = realpath(BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private');
    if ($baseReal === false) {
        return '';
    }
    $candidate = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $real = realpath($candidate);
    if ($real !== false) {
        if (!str_starts_with($real, $baseReal . DIRECTORY_SEPARATOR)) {
            return '';
        }
        return $real;
    }
    return $candidate;
}

function icon_svg(string $name, int $width = 18, int $height = 18, string $class = ''): string
{
    static $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'folder' => '<path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'gavel' => '<path d="m14 13-7.5 7.5a2.12 2.12 0 0 1-3-3L11 10"/><path d="m16 16 6-6M8 8l6-6M9 7l8 8M21 11l-8-8"/>',
        'calculator' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8M16 14v4M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M8 18h.01M12 18h.01"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/>',
        'alert-triangle' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/>',
        'file' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2m-7.07-2.93 1.41-1.41m11.32-11.32 1.41-1.41M2 12h2m16 0h2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'user' => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
        'eye' => '<path d="M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0"/><circle cx="12" cy="12" r="3"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'briefcase' => '<path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/><rect width="20" height="14" x="2" y="6" rx="2"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'image' => '<rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
        'clipboard' => '<rect width="8" height="4" x="8" y="2" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M12 11h4M12 16h4M8 11h.01M8 16h.01"/>',
        'calendar' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'scale' => '<path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM2 16l3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1ZM7 21h10M12 3v18M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/>',
        'home' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .71-1.53l7-6a2 2 0 0 1 2.58 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'hardhat' => '<path d="M2 18a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v2z"/><path d="M10 10V5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v5"/><path d="M4 15v-3a6 6 0 0 1 6-6h0"/><path d="M14 6h0a6 6 0 0 1 6 6v3"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'credit-card' => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'banknotes' => '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'cog' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'smartphone' => '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
        'tablet' => '<rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><line x1="12" x2="12.01" y1="18" y2="18"/>',
        'monitor' => '<rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/>',
        'home-solid' => '<path fill="currentColor" stroke="none" d="M12.71 2.29a1 1 0 0 0-1.42 0l-9 9a1 1 0 0 0 .71 1.71H5v7a2 2 0 0 0 2 2h3v-6h4v6h3a2 2 0 0 0 2-2v-7h2a1 1 0 0 0 .71-1.71l-9-9Z"/>',
        'gavel-solid' => '<path fill="currentColor" stroke="none" d="m14.5 2.5 7 7-2.83 2.83-7-7L14.5 2.5Zm-4.95 4.95 7 7-2.12 2.12-7-7 2.12-2.12ZM9.9 12.1l2 2-7.5 7.5a1.5 1.5 0 0 1-2.12-2.12l7.62-7.38Z"/>',
        'briefcase-solid' => '<path fill="currentColor" stroke="none" d="M9 3a2 2 0 0 0-2 2v2H4a2 2 0 0 0-2 2v3h20V9a2 2 0 0 0-2-2h-3V5a2 2 0 0 0-2-2H9Zm0 2h6v2H9V5ZM2 14v5a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5H14v1a1 1 0 0 1-1 1h-2a1 1 0 0 1-1-1v-1H2Z"/>',
        'card-solid' => '<path fill="currentColor" stroke="none" d="M4 4a2 2 0 0 0-2 2v2h20V6a2 2 0 0 0-2-2H4Zm18 7H2v7a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-7ZM6 15h4a1 1 0 1 1 0 2H6a1 1 0 1 1 0-2Z"/>',
        'calendar-solid' => '<path fill="currentColor" stroke="none" d="M7 2a1 1 0 0 1 1 1v1h8V3a1 1 0 1 1 2 0v1h1a3 3 0 0 1 3 3v3H2V7a3 3 0 0 1 3-3h1V3a1 1 0 0 1 1-1Zm15 10H2v7a3 3 0 0 0 3 3h14a3 3 0 0 0 3-3v-7ZM7 15h3v3H7v-3Z"/>',
        'settings-solid' => '<path fill="currentColor" stroke="none" fill-rule="evenodd" d="M10.17 2.17a2 2 0 0 1 3.66 0l.35.8a1 1 0 0 0 1.32.51l.8-.34a2 2 0 0 1 2.58 2.58l-.34.8a1 1 0 0 0 .51 1.32l.8.35a2 2 0 0 1 0 3.66l-.8.35a1 1 0 0 0-.51 1.32l.34.8a2 2 0 0 1-2.58 2.58l-.8-.34a1 1 0 0 0-1.32.51l-.35.8a2 2 0 0 1-3.66 0l-.35-.8a1 1 0 0 0-1.32-.51l-.8.34a2 2 0 0 1-2.58-2.58l.34-.8a1 1 0 0 0-.51-1.32l-.8-.35a2 2 0 0 1 0-3.66l.8-.35a1 1 0 0 0 .51-1.32l-.34-.8a2 2 0 0 1 2.58-2.58l.8.34a1 1 0 0 0 1.32-.51l.35-.8ZM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z" clip-rule="evenodd"/>',
    ];
    $cls = $class !== '' ? ' class="' . e($class) . '"' : '';
    return '<svg width="' . $width . '" height="' . $height . '"' . $cls . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function status_badge(string $status, string $type = 'project', string $extraClass = ''): string
{
    static $map = [
        'project' => [
            'draft' => ['Draf', 'slate'], 'procurement' => ['Pengadaan', 'navy'],
            'contracted' => ['Terkontrak', 'violet'], 'ongoing' => ['Berjalan', 'amber'],
            'handover' => ['Serah Terima', 'violet'], 'retention' => ['Masa Retensi', 'navy'],
            'closed' => ['Selesai', 'emerald'], 'cancelled' => ['Dibatalkan', 'rose'],
        ],
        'tender' => [
            'draft' => ['Menunggu Persetujuan', 'amber'], 'published' => ['Dibuka', 'emerald'],
            'evaluation' => ['Evaluasi', 'amber'], 'awarded' => ['Pemenang Ditetapkan', 'violet'],
            'failed' => ['Gagal', 'rose'], 'cancelled' => ['Ditolak / Batal', 'rose'],
        ],
        'bid' => [
            'draft' => ['Draf', 'slate'], 'submitted' => ['Terkirim', 'navy'],
            'withdrawn' => ['Ditarik', 'slate'], 'shortlisted' => ['Shortlist', 'amber'],
            'won' => ['Menang', 'emerald'], 'lost' => ['Kalah', 'slate'], 'disqualified' => ['Gugur', 'rose'],
        ],
        'contract' => [
            'draft' => ['Draf', 'slate'], 'pending_signature' => ['Menunggu TTD', 'amber'],
            'active' => ['Aktif', 'emerald'], 'suspended' => ['Ditangguhkan', 'rose'],
            'handover' => ['Serah Terima', 'violet'], 'retention' => ['Retensi', 'navy'],
            'completed' => ['Selesai', 'emerald'], 'terminated' => ['Diputus', 'rose'],
        ],
        'milestone' => [
            'locked' => ['Terkunci', 'slate'], 'awaiting_payment' => ['Menunggu Pembayaran', 'amber'],
            'funded' => ['Dana di Escrow', 'navy'], 'under_review' => ['Review Progres', 'violet'],
            'approved' => ['Disetujui', 'emerald'], 'disbursed' => ['Dicairkan', 'emerald'],
            'disputed' => ['Sengketa', 'rose'], 'cancelled' => ['Dibatalkan', 'rose'],
        ],
        'verification' => [
            'unverified' => ['Belum Verifikasi', 'slate'], 'pending' => ['Menunggu Verifikasi', 'amber'],
            'verified' => ['Terverifikasi', 'emerald'], 'approved' => ['Disetujui', 'emerald'],
            'rejected' => ['Ditolak', 'rose'], 'suspended' => ['Ditangguhkan', 'rose'],
            'expired' => ['Kedaluwarsa', 'slate'],
        ],
        'document' => [
            'pending' => ['Menunggu Review', 'amber'], 'approved' => ['Disetujui', 'emerald'],
            'rejected' => ['Ditolak', 'rose'], 'expired' => ['Kedaluwarsa', 'slate'],
        ],
        'dispute' => [
            'open' => ['Terbuka', 'rose'], 'under_review' => ['Ditinjau', 'amber'],
            'awaiting_response' => ['Menunggu Respon', 'amber'], 'resolved' => ['Selesai', 'emerald'],
            'closed' => ['Ditutup', 'slate'],
        ],
        'booking' => [
            'requested' => ['Menunggu Survei', 'amber'], 'survey_scheduled' => ['Survei Dijadwalkan', 'navy'],
            'surveyed' => ['Sudah Disurvei', 'violet'], 'quoted' => ['Penawaran Dikirim', 'amber'],
            'accepted' => ['Disetujui (SPK)', 'emerald'], 'declined' => ['Ditolak', 'rose'],
            'cancelled' => ['Dibatalkan', 'rose'], 'expired' => ['Kedaluwarsa', 'slate'],
        ],
        'invoice' => [
            'unpaid' => ['Menunggu Bayar', 'amber'], 'overdue' => ['Terlambat', 'rose'],
            'paid' => ['Lunas (Escrow)', 'emerald'], 'cancelled' => ['Dibatalkan', 'slate'],
            'void' => ['Void', 'slate'],
        ],
        'addendum' => [
            'draft' => ['Draf', 'slate'], 'proposed' => ['Menunggu Respon', 'amber'],
            'pending_approval' => ['Menunggu Respon', 'amber'], 'approved' => ['Disetujui', 'emerald'],
            'rejected' => ['Ditolak', 'rose'], 'cancelled' => ['Dibatalkan', 'slate'],
        ],
        'progress' => [
            'submitted' => ['Menunggu Review', 'amber'], 'approved' => ['Disetujui', 'emerald'],
            'revision_requested' => ['Perlu Revisi', 'rose'], 'rejected' => ['Ditolak', 'rose'],
        ],
        'retention' => [
            'held' => ['Ditahan (Escrow)', 'navy'], 'claimed' => ['Diklaim', 'amber'],
            'released' => ['Dilepas', 'emerald'], 'forfeited' => ['Dialihkan (Sengketa)', 'rose'],
        ],
        'handover' => [
            'draft' => ['Draf', 'slate'], 'pending_signature' => ['Menunggu TTD Pihak Lawan', 'amber'],
            'signed' => ['Ditandatangani', 'emerald'], 'rejected' => ['Ditolak', 'rose'],
        ],
    ];

    [$defaultLabel, $color] = $map[$type][$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'slate'];
    $transKey = "ui.status.{$type}.{$status}";
    $translated = __($transKey);
    $label = $translated !== $transKey ? $translated : $defaultLabel;
    $cls = trim("badge badge-{$color} {$extraClass}");
    return '<span class="' . e($cls) . '">' . e($label) . '</span>';
}

function stat_card(
    string $label,
    string $value,
    ?string $hint = null,
    string $tone = 'blue',
    string $icon = 'dashboard',
    ?string $href = null,
    bool $trend = false,
    bool $rawValue = false,
    bool $isText = false
): string {
    $toneMap = [
        'navy'   => 'blue',
        'violet' => 'purple',
        'slate'  => 'blue',
    ];
    $mappedTone = $toneMap[$tone] ?? $tone;

    $classes = 'card stat stat--iconic' . ($href ? ' stat--link' : '');
    $tagOpen = $href ? '<a href="' . e($href) . '" class="' . $classes . '">' : '<div class="' . $classes . '">';
    $tagClose = $href ? '</a>' : '</div>';

    $valCls = 'stat-value' . ($isText ? ' stat-value--text' : '');
    $valTitle = ($isText && !$rawValue) ? ' title="' . e($value) . '"' : '';
    $valContent = $rawValue ? $value : e($value);

    $hintHtml = '';
    if ($hint !== null && $hint !== '') {
        $hintCls = 'stat-hint' . ($trend ? ' stat-hint--trend' : '');
        $hintHtml = '<div class="' . $hintCls . '">' . e($hint) . '</div>';
    }

    $chevron = $href
        ? '<span class="stat-chevron" aria-hidden="true">' . icon_svg('chevron-right', 16, 16) . '</span>'
        : '';

    return $tagOpen
        . '<div class="stat-icon stat-icon--' . e($mappedTone) . '" aria-hidden="true">' . icon_svg($icon, 22, 22) . '</div>'
        . '<div class="stat-body">'
        . '<div class="stat-label">' . e($label) . '</div>'
        . '<div class="' . $valCls . '"' . $valTitle . '>' . $valContent . '</div>'
        . $hintHtml
        . '</div>'
        . $chevron
        . $tagClose;
}

function dashboard_hero(
    string $title,
    string $subtitle,
    string $ctaLabel = 'Mulai Sekarang',
    ?string $ctaHref = null
): string {
    $actions = '';
    if ($ctaHref !== null && $ctaHref !== '') {
        $cleanCta = trim((string) preg_replace('/\s*(?:→|&rarr;)\s*$/u', '', $ctaLabel));
        $actions = '<div class="dash-hero-actions">'
            . '<a href="' . e($ctaHref) . '" class="btn btn-hero">'
            . '<span>' . e($cleanCta) . '</span>'
            . icon_svg('arrow-right', 16, 16)
            . '</a></div>';
    }

    return '<section class="dash-hero" aria-label="Ringkasan Platform">'
        . '<img src="' . e(asset('images/hero-construction.jpg')) . '" alt="Konstruksi bangunan modern dan tower crane" class="dash-hero-photo">'
        . '<div class="dash-hero-overlay" aria-hidden="true"></div>'
        . '<div class="dash-hero-content">'
        . '<h2>' . e($title) . '</h2>'
        . '<p>' . e($subtitle) . '</p>'
        . $actions
        . '</div>'
        . '</section>';
}
