<?php

declare(strict_types=1);

namespace Core;

/**
 * Manajemen sesi, CSRF, flash message, old input, dan error validasi PHP Native.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = Request::current()->isSecure();
        $expireOnClose = (bool) config('session.expire_on_close', true);
        $lifetime = $expireOnClose ? 0 : ((int) config('session.lifetime', 30) * 60);

        session_name('mytender_session');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        // Gunakan direktori sesi privat aplikasi bila tersedia agar GC OS (24 menit) tidak memutus sesi "Ingat Saya" 7 hari
        $sessDir = BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions';
        if (!is_dir($sessDir)) {
            @mkdir($sessDir, 0700, true);
        }
        if (is_dir($sessDir) && is_writable($sessDir)) {
            session_save_path($sessDir);
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        // GC >= 7 hari untuk mendukung Remember Me (idle timeout 15/30 menit ditegakkan di Auth::checkSessionValidity)
        ini_set('session.gc_maxlifetime', (string) max(7 * 86400, (int) config('session.lifetime', 30) * 60));
        session_start();

        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        // Rotasi flash dari request sebelumnya ke _flash_current (jangan hapus flash pada XHR/AJAX, /storage/, atau aset statis 404)
        $req = Request::current();
        $reqPath = strtolower($req->path());
        $isStaticAsset = preg_match('/\.(png|jpe?g|webp|gif|svg|ico|css|js|woff2?|ttf|map)$/', $reqPath) === 1;
        if (!$req->expectsJson() && !str_starts_with($reqPath, '/storage/') && !$isStaticAsset) {
            $_SESSION['_flash_current'] = $_SESSION['_flash_next'] ?? [];
            $_SESSION['_flash_next'] = [];
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['_flash_current'] = [];
        $_SESSION['_flash_next'] = [];
    }

    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash_next'][$key] = $value;
    }

    public static function flashNow(string $key, mixed $value): void
    {
        $_SESSION['_flash_current'][$key] = $value;
    }

    public static function reflash(): void
    {
        foreach (($_SESSION['_flash_current'] ?? []) as $k => $v) {
            $_SESSION['_flash_next'][$k] = $v;
        }
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return $_SESSION['_flash_current'][$key] ?? $default;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        $expected = self::csrfToken();
        return is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function flashInput(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['current_password'], $input['_token']);
        self::flash('_old_input', $input);
    }

    public static function old(string $key, mixed $default = ''): mixed
    {
        $old = self::getFlash('_old_input', []);
        return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
    }

    /**
     * @param array<string, string> $errors
     */
    public static function flashErrors(array $errors): void
    {
        self::flash('_errors', $errors);
    }

    /**
     * @return array<string, string>
     */
    public static function errors(): array
    {
        $errs = self::getFlash('_errors', []);
        return is_array($errs) ? $errs : [];
    }

    /**
     * Membaca error validasi yang baru saja di-flash untuk request berikutnya.
     *
     * @return array<string, string>
     */
    public static function peekNextErrors(): array
    {
        $errs = $_SESSION['_flash_next']['_errors'] ?? [];
        return is_array($errs) ? $errs : [];
    }
}
