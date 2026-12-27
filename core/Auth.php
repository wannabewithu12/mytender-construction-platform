<?php

declare(strict_types=1);

namespace Core;

use App\Services\DeviceDetectorService;

/**
 * Autentikasi, RBAC, idle timeout, dan pelacakan perangkat login PHP Native.
 */
final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $cachedUser = null;
    private static bool $loaded = false;
    /** @var array<string, mixed>|null */
    private static ?array $cachedContractor = null;
    private static bool $contractorLoaded = false;

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$cachedUser;
        }
        self::$loaded = true;

        $uid = Session::get('auth_user_id');
        if (!$uid) {
            return null;
        }

        $user = Database::getInstance()->fetch(
            'SELECT * FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1',
            [(int) $uid]
        );

        self::$cachedUser = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function guest(): bool
    {
        return self::user() === null;
    }

    public static function isRole(string ...$roles): bool
    {
        $u = self::user();
        return $u !== null && in_array((string) $u['role'], $roles, true);
    }

    public static function isAdmin(): bool
    {
        return self::isRole('admin');
    }

    public static function isClient(): bool
    {
        return self::isRole('client');
    }

    public static function isContractor(): bool
    {
        return self::isRole('contractor');
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function contractorProfile(): ?array
    {
        if (self::$contractorLoaded) {
            return self::$cachedContractor;
        }
        self::$contractorLoaded = true;
        $u = self::user();
        if (!$u || $u['role'] !== 'contractor') {
            return null;
        }
        self::$cachedContractor = Database::getInstance()->fetch(
            'SELECT * FROM contractor_profiles WHERE user_id = ? AND deleted_at IS NULL LIMIT 1',
            [(int) $u['id']]
        );
        return self::$cachedContractor;
    }

    public static function isVerifiedContractor(): bool
    {
        $p = self::contractorProfile();
        return $p !== null && ($p['verification_status'] ?? '') === 'verified';
    }

    public static function banMessage(array $user): string
    {
        $reason = trim((string) ($user['ban_reason'] ?? ''));
        if ($reason !== '') {
            return "Akun Anda telah diblokir oleh Administrator. Alasan: {$reason}";
        }
        return 'Akun Anda dinonaktifkan oleh Administrator. Hubungi tim dukungan MyTender.';
    }

    /**
     * Login pengguna, regenerasi sesi, buat token keamanan sesi, dan catat perangkat aktif.
     */
    public static function login(array $user, bool $remember = false): void
    {
        $isAdmin = ((string) ($user['role'] ?? '')) === 'admin';
        $effectiveRemember = $remember && !$isAdmin;

        // Sesuaikan masa berlaku cookie SEBELUM regenerasi sesi agar tidak mengirim 2 header Set-Cookie bentrok
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            $expireOnClose = (bool) config('session.expire_on_close', true);
            $defaultLifetime = $expireOnClose ? 0 : ((int) config('session.lifetime', 30) * 60);
            session_set_cookie_params([
                'lifetime' => $effectiveRemember ? (7 * 86400) : $defaultLifetime,
                'path'     => '/',
                'domain'   => '',
                'secure'   => Request::current()->isSecure(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        Session::regenerate();
        $token = bin2hex(random_bytes(32));
        $now = now_str();

        Session::put('auth_user_id', (int) $user['id']);
        Session::put('session_login_token', $token);
        Session::put('session_last_activity', time());
        Session::put('session_persistent', $effectiveRemember);

        $db = Database::getInstance();
        $db->update('users', ['last_login_at' => $now], 'id = ?', [(int) $user['id']]);

        // Deteksi & simpan perangkat login (wajib tercatat agar pencabutan sesi fail-closed)
        $info = (new DeviceDetectorService())->detect(Request::current());
        Session::put('current_device_info', $info);

        try {
            $db->insert('user_login_devices', [
                'user_id'            => (int) $user['id'],
                'session_id'         => session_id(),
                'session_token'      => $token,
                'device_fingerprint' => $info['device_fingerprint'],
                'device_type'        => $info['device_type'],
                'device_name'        => $info['device_name'],
                'os_name'            => $info['os_name'],
                'os_version'         => $info['os_version'],
                'browser_name'       => $info['browser_name'],
                'browser_version'    => $info['browser_version'],
                'ip_address'         => substr((string) $info['ip_address'], 0, 45),
                'is_trusted'         => 1,
                'logged_in_at'       => $now,
                'last_active_at'     => $now,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
        } catch (\Throwable $e) {
            log_app('error', 'Gagal mencatat user_login_devices saat login: ' . $e->getMessage());
            Session::destroy();
            throw new \RuntimeException('Gagal membuat sesi perangkat yang aman. Silakan coba login kembali.');
        }

        self::$cachedUser = $user;
        self::$loaded = true;
        self::$cachedContractor = null;
        self::$contractorLoaded = false;
    }

    public static function logout(): void
    {
        $uid = Session::get('auth_user_id');
        $token = Session::get('session_login_token');
        if ($uid && $token) {
            try {
                Database::getInstance()->update(
                    'user_login_devices',
                    ['logged_out_at' => now_str(), 'updated_at' => now_str()],
                    'user_id = ? AND session_token = ? AND logged_out_at IS NULL',
                    [(int) $uid, (string) $token]
                );
            } catch (\Throwable) {
            }
        }
        Session::destroy();
        self::$cachedUser = null;
        self::$loaded = false;
        self::$cachedContractor = null;
        self::$contractorLoaded = false;
    }

    /**
     * Memeriksa idle timeout, status ban, dan pencabutan perangkat aktif.
     * Mengembalikan pesan alasan logout bila sesi tidak valid, atau null bila aman.
     */
    public static function checkSessionValidity(): ?string
    {
        $user = self::user();
        if (!$user) {
            return null;
        }

        // 1. Cek apakah akun dibanned/dinonaktifkan
        if (empty($user['is_active']) || !empty($user['banned_at'])) {
            $msg = self::banMessage($user);
            self::logout();
            return $msg;
        }

        // 2. Cek apakah perangkat sesi valid dan belum dicabut (fail-closed)
        $token = (string) Session::get('session_login_token', '');
        if ($token === '') {
            self::logout();
            return 'Sesi perangkat tidak valid. Silakan login kembali.';
        }
        $device = Database::getInstance()->fetch(
            'SELECT logged_out_at FROM user_login_devices WHERE user_id = ? AND session_token = ? LIMIT 1',
            [(int) $user['id'], $token]
        );
        if (!$device || $device['logged_out_at'] !== null) {
            self::logout();
            return 'Sesi perangkat ini telah diakhiri dari pengaturan akun. Silakan login kembali.';
        }

        // 3. Cek idle timeout (Admin SELALU wajib 15 menit meski Remember Me dicentang; User 30 menit)
        $isPersistent = (bool) Session::get('session_persistent', false);
        $isAdmin = ((string) $user['role']) === 'admin';
        if ($isAdmin || !$isPersistent) {
            $timeoutMin = $isAdmin
                ? max(1, (int) config('session.admin_idle_timeout_minutes', 15))
                : max(1, (int) config('session.idle_timeout_minutes', 30));
            $last = (int) Session::get('session_last_activity', time());
            if ((time() - $last) > ($timeoutMin * 60)) {
                self::logout();
                return "Sesi Anda berakhir otomatis karena tidak ada aktivitas selama {$timeoutMin} menit. Silakan login kembali.";
            }
        }

        Session::put('session_last_activity', time());

        // Perbarui last_active_at perangkat tiap >= 60 detik
        $lastDbTouch = (int) Session::get('_device_touched_at', 0);
        if ($token !== '' && (time() - $lastDbTouch) >= 60) {
            Session::put('_device_touched_at', time());
            try {
                Database::getInstance()->update(
                    'user_login_devices',
                    ['last_active_at' => now_str(), 'updated_at' => now_str()],
                    'user_id = ? AND session_token = ? AND logged_out_at IS NULL',
                    [(int) $user['id'], $token]
                );
            } catch (\Throwable) {
            }
        }

        return null;
    }

    public static function resetCache(): void
    {
        self::$cachedUser = null;
        self::$loaded = false;
        self::$cachedContractor = null;
        self::$contractorLoaded = false;
    }
}
