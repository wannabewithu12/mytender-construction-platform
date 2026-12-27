<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use App\Services\MailService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;

/**
 * Verifikasi alamat email pendaftaran reguler berbasis token ter-hash (berlaku 24 jam).
 */
final class EmailVerificationController
{
    private const TOKEN_TTL_SECONDS = 86400;

    /**
     * Menerbitkan token verifikasi email baru dan mengirim tautannya via MailService.
     *
     * @return array{ok: bool, provider: string, message_id: ?string, error: ?string}
     */
    public static function issueAndSend(int $userId, string $name, string $email): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $cacheKey = 'email_verify:' . hash('sha256', $plainToken);
        $userIndexKey = 'email_verify_user:' . $userId;
        $exp = time() + self::TOKEN_TTL_SECONDS;
        $payload = json_encode([
            'user_id' => $userId,
            'email'   => strtolower(trim($email)),
        ], JSON_UNESCAPED_UNICODE);

        $db = db();
        // Cabut token verifikasi lama milik user yang sama agar hanya tautan terbaru yang berlaku
        $prevKey = $db->fetchValue('SELECT `value` FROM `cache` WHERE `key` = ? LIMIT 1', [$userIndexKey]);
        if (is_string($prevKey) && $prevKey !== '' && $prevKey !== $cacheKey) {
            $db->delete('cache', '`key` = ?', [$prevKey]);
        }

        $db->query(
            'INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expiration` = VALUES(`expiration`)',
            [$cacheKey, $payload, $exp]
        );
        $db->query(
            'INSERT INTO `cache` (`key`, `value`, `expiration`) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expiration` = VALUES(`expiration`)',
            [$userIndexKey, $cacheKey, $exp]
        );

        $verifyUrl = full_url('/verifikasi-email/' . $plainToken);
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = MailService::renderTemplate(
            'Verifikasi Alamat Email Anda',
            "<p>Halo <strong>{$safeName}</strong>,</p><p>Terima kasih telah mendaftar di MyTender. Klik tombol di bawah ini untuk memverifikasi alamat email Anda agar dapat membuat tender, mengirim penawaran, atau melakukan Direct Booking.</p>",
            'Verifikasi Email Sekarang',
            $verifyUrl,
            'Tautan verifikasi ini berlaku selama 24 jam. Abaikan email ini jika Anda tidak merasa mendaftar di MyTender.'
        );
        $text = "Halo {$name},\n\nVerifikasi email MyTender Anda melalui tautan berikut (berlaku 24 jam):\n{$verifyUrl}\n";

        return (new MailService())->send($email, $name, 'Verifikasi Alamat Email — MyTender', $html, $text);
    }

    public function verify(Request $request, string $token): never
    {
        $token = trim($token);
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            $target = Auth::check() ? route('dashboard') : route('login');
            redirect($target, 'error', 'Tautan verifikasi email tidak valid.');
        }

        $cacheKey = 'email_verify:' . hash('sha256', $token);
        $db = db();
        $row = $db->fetch('SELECT `value`, `expiration` FROM `cache` WHERE `key` = ? LIMIT 1', [$cacheKey]);
        if (!$row || (int) $row['expiration'] < time()) {
            $db->delete('cache', '`key` = ?', [$cacheKey]);
            $target = Auth::check() ? route('dashboard') : route('login');
            redirect($target, 'error', 'Tautan verifikasi email sudah kedaluwarsa atau telah digunakan.');
        }

        $data = json_decode((string) $row['value'], true);
        $uid = is_array($data) ? (int) ($data['user_id'] ?? 0) : 0;
        $expectedEmail = is_array($data) ? strtolower((string) ($data['email'] ?? '')) : '';

        $user = $uid > 0 ? $db->fetch(
            'SELECT id, email, role, email_verified_at FROM users WHERE id = ? AND is_active = 1 AND banned_at IS NULL AND deleted_at IS NULL LIMIT 1',
            [$uid]
        ) : null;

        if (!$user || strtolower((string) $user['email']) !== $expectedEmail) {
            $db->delete('cache', '`key` = ?', [$cacheKey]);
            $target = Auth::check() ? route('dashboard') : route('login');
            redirect($target, 'error', 'Akun verifikasi tidak ditemukan atau sudah tidak aktif.');
        }

        $now = now_str();
        $db->transaction(function () use ($db, $uid, $cacheKey, $now, $user): void {
            if (empty($user['email_verified_at'])) {
                $db->update('users', ['email_verified_at' => $now, 'updated_at' => $now], 'id = ?', [$uid]);
            }
            $db->delete('cache', '`key` = ?', [$cacheKey]);
            $db->delete('cache', '`key` = ?', ['email_verify_user:' . $uid]);
        });

        Auth::resetCache();
        AuditService::record(
            'auth.email_verified',
            'App\\Models\\User',
            $uid,
            null,
            ['email' => $expectedEmail],
            'Alamat email pengguna berhasil diverifikasi.',
            $uid,
            (string) $user['role']
        );

        $target = Auth::check() ? route('dashboard') : route('login');
        redirect($target, 'success', 'Alamat email Anda berhasil diverifikasi! Semua fitur MyTender kini aktif.');
    }

    public function resend(Request $request): never
    {
        $user = (array) Auth::user();
        if (!empty($user['email_verified_at'])) {
            back('info', 'Alamat email Anda sudah terverifikasi.');
        }

        $bucket = RateLimiter::bucketKey('email_verify_resend', (string) $user['id']);
        if (!RateLimiter::allow($bucket, 3, 900)) {
            $wait = max(1, (int) ceil(RateLimiter::availableIn($bucket) / 60));
            back('error', "Terlalu banyak permintaan kirim ulang verifikasi. Coba lagi dalam {$wait} menit.");
        }

        $res = self::issueAndSend((int) $user['id'], (string) $user['name'], (string) $user['email']);
        if (!$res['ok']) {
            back('warning', 'Gagal mengirim email verifikasi saat ini. Pastikan layanan email sudah dikonfigurasi atau coba beberapa saat lagi.');
        }

        back('success', 'Tautan verifikasi email baru telah dikirim ke ' . $user['email'] . '.');
    }
}
