<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use App\Services\MailService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;
use Core\Session;
use Core\Validator;

final class LoginController
{
    private const OTP_TTL_SECONDS = 300;
    private const OTP_RESEND_COOLDOWN = 60;
    private const OTP_MAX_ATTEMPTS = 5;
    private const DEFAULT_OTP_EXEMPT_EMAILS = [
        'admin@mytender.web.id',
        'klien@mytender.web.id',
        'kontraktor@mytender.web.id',
    ];

    public function create(Request $request): string
    {
        return view('auth.login');
    }

    public function store(Request $request): never
    {
        $v = new Validator($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $email = strtolower($v->validated()['email']);
        $password = (string) $request->input('password', '');
        $remember = !empty($request->input('remember'));
        $ip = $request->ip();

        // Pembatasan laju 3-lapis berbasis DB `cache`:
        // 1) IP+email (5/60s), 2) IP (25/60s anti-spraying), 3) email (15/900s anti-distributed brute-force)
        $ipEmailKey = RateLimiter::bucketKey('login_ip_email', $ip . '|' . $email);
        $ipKey = RateLimiter::bucketKey('login_ip', $ip);
        $emailKey = RateLimiter::bucketKey('login_email', $email);

        if (
            RateLimiter::tooManyAttempts($ipEmailKey, 5)
            || RateLimiter::tooManyAttempts($ipKey, 25)
            || RateLimiter::tooManyAttempts($emailKey, 15)
        ) {
            Session::flashInput($request->all());
            Session::flashErrors(['email' => 'Terlalu banyak percobaan login. Silakan tunggu beberapa menit sebelum mencoba kembali.']);
            back('error', 'Terlalu banyak percobaan login. Silakan tunggu beberapa menit sebelum mencoba kembali.');
        }

        $user = db()->fetch('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1', [$email]);
        // Dummy hash verify agar waktu respons konstan (anti timing side-channel)
        $dummyHash = '$2y$12$KIXQ1V7w6M0p7Q1V7w6M0u2x8y5Z3a1b2c3d4e5f6g7h8i9j0k1l2';
        $passwordOk = $user
            ? password_verify($password, (string) $user['password'])
            : (password_verify($password, $dummyHash) && false);

        if (!$user || !$passwordOk) {
            RateLimiter::hit($ipEmailKey, 60);
            RateLimiter::hit($ipKey, 60);
            RateLimiter::hit($emailKey, 900);
            Session::flashInput($request->all());
            Session::flashErrors(['email' => 'Email atau kata sandi tidak sesuai.']);
            back('error', 'Email atau kata sandi tidak sesuai.');
        }

        if (empty($user['is_active']) || !empty($user['banned_at'])) {
            $msg = Auth::banMessage($user);
            Session::flashInput($request->all());
            Session::flashErrors(['email' => $msg]);
            back('error', $msg);
        }

        RateLimiter::clear($ipEmailKey);

        $intended = (string) Session::get('url_intended', '');
        Session::forget('url_intended');
        $isSafeIntended = $intended !== ''
            && str_starts_with($intended, '/')
            && !str_starts_with($intended, '//')
            && !str_starts_with($intended, '/\\');
        $target = $isSafeIntended ? $intended : route('dashboard');

        self::startOtpChallenge($user, $remember, 'password', $target);
    }

    /**
     * Memulai verifikasi OTP 6 digit ke email pengguna (berlaku untuk login Email/Sandi & Google OAuth).
     *
     * @param array<string, mixed> $user
     */
    public static function startOtpChallenge(
        array $user,
        bool $remember = false,
        string $method = 'password',
        ?string $targetUrl = null
    ): never {
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $name = (string) ($user['name'] ?? 'Pengguna MyTender');
        $uid = (int) ($user['id'] ?? 0);

        if ($uid <= 0 || $email === '') {
            redirect(route('login'), 'error', 'Data akun tidak valid untuk verifikasi OTP.');
        }

        // Pengecualian OTP untuk akun dummy/demo agar penguji dapat masuk langsung tanpa akses inbox
        if (self::isOtpExemptEmail($email)) {
            $target = $targetUrl ?: route('dashboard');
            Auth::login($user, $remember);
            $auditEvent = $method === 'google' ? 'auth.google_login' : 'auth.login';
            AuditService::record($auditEvent, 'App\\Models\\User', $uid, null, [
                'method'     => $method,
                'otp_exempt' => true,
            ], 'Login akun demo/dummy (pengecualian OTP).');
            redirect($target, 'success', self::greetingMessage($user));
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nonce = bin2hex(random_bytes(16));
        $nowTs = time();

        $res = self::sendOtpEmail($email, $name, $otp, $method);
        if (!$res['ok']) {
            log_app('error', "[LoginOTP] Gagal mengirim OTP ke {$email}: " . ($res['error'] ?? 'unknown'));
            redirect(route('login'), 'error', 'Gagal mengirim kode OTP ke email Anda. Pastikan layanan email aktif lalu coba kembali.');
        }

        if (strtolower((string) config('app.env', 'production')) === 'local') {
            log_app('info', "[LoginOTP][LOCAL] Email={$email} | OTP={$otp}");
        }

        Session::put('login_otp_pending', [
            'user_id'      => $uid,
            'email'        => $email,
            'name'         => $name,
            'remember'     => $remember,
            'method'       => $method,
            'target_url'   => $targetUrl ?: route('dashboard'),
            'nonce'        => $nonce,
            'otp_hash'     => hash('sha256', $otp . '|' . $nonce),
            'attempts'     => 0,
            'expires_at'   => $nowTs + self::OTP_TTL_SECONDS,
            'last_sent_at' => $nowTs,
        ]);

        redirect(
            route('login.otp'),
            'info',
            'Kode OTP 6 digit telah dikirim ke ' . self::maskEmail($email) . '. Berlaku selama 5 menit.'
        );
    }

    public function showOtpForm(Request $request): string
    {
        $pending = Session::get('login_otp_pending');
        if (!is_array($pending) || empty($pending['user_id'])) {
            redirect(route('login'), 'warning', 'Sesi verifikasi OTP tidak ditemukan. Silakan masuk kembali.');
        }

        $remainingSec = max(0, (int) ($pending['expires_at'] ?? 0) - time());
        $resendWaitSec = max(0, self::OTP_RESEND_COOLDOWN - (time() - (int) ($pending['last_sent_at'] ?? 0)));
        $maskedEmail = self::maskEmail((string) ($pending['email'] ?? ''));
        $methodLabel = ((string) ($pending['method'] ?? 'password')) === 'google' ? 'Google OAuth' : 'Email & Sandi';

        return view('auth.otp', compact('maskedEmail', 'remainingSec', 'resendWaitSec', 'methodLabel'));
    }

    public function verifyOtp(Request $request): never
    {
        $pending = Session::get('login_otp_pending');
        if (!is_array($pending) || empty($pending['user_id'])) {
            redirect(route('login'), 'warning', 'Sesi verifikasi OTP sudah berakhir. Silakan login kembali.');
        }

        if (time() > (int) ($pending['expires_at'] ?? 0)) {
            Session::forget('login_otp_pending');
            redirect(route('login'), 'error', 'Kode OTP telah kedaluwarsa (lebih dari 5 menit). Silakan login ulang.');
        }

        $uid = (int) $pending['user_id'];
        $verifyBucket = RateLimiter::bucketKey('login_otp_verify', $request->ip() . '|' . $uid);
        if (!RateLimiter::allow($verifyBucket, 10, 300)) {
            Session::forget('login_otp_pending');
            redirect(route('login'), 'error', 'Terlalu banyak percobaan OTP. Silakan tunggu beberapa menit lalu login ulang.');
        }

        $code = preg_replace('/\D+/', '', $request->string('otp', '')) ?? '';
        if (strlen($code) !== 6) {
            Session::flashErrors(['otp' => 'Masukkan 6 digit kode OTP angka dari email Anda.']);
            back('error', 'Masukkan 6 digit kode OTP angka dari email Anda.');
        }

        $expectedHash = (string) ($pending['otp_hash'] ?? '');
        $nonce = (string) ($pending['nonce'] ?? '');
        $actualHash = hash('sha256', $code . '|' . $nonce);

        if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
            $attempts = ((int) ($pending['attempts'] ?? 0)) + 1;
            if ($attempts >= self::OTP_MAX_ATTEMPTS) {
                Session::forget('login_otp_pending');
                redirect(route('login'), 'error', 'Kode OTP salah terlalu banyak kali. Silakan login kembali untuk meminta kode baru.');
            }
            $pending['attempts'] = $attempts;
            Session::put('login_otp_pending', $pending);
            $sisa = self::OTP_MAX_ATTEMPTS - $attempts;
            Session::flashErrors(['otp' => "Kode OTP tidak sesuai. Sisa percobaan: {$sisa} kali."]);
            back('error', "Kode OTP tidak sesuai. Sisa percobaan: {$sisa} kali.");
        }

        $user = db()->fetch('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1', [$uid]);
        Session::forget('login_otp_pending');

        if (!$user || empty($user['is_active']) || !empty($user['banned_at'])) {
            $msg = $user ? Auth::banMessage($user) : 'Akun tidak ditemukan atau sudah tidak aktif.';
            redirect(route('login'), 'error', $msg);
        }

        $remember = !empty($pending['remember']);
        $method = (string) ($pending['method'] ?? 'password');
        $target = (string) ($pending['target_url'] ?? route('dashboard'));

        Auth::login($user, $remember);

        $auditEvent = $method === 'google' ? 'auth.google_login' : 'auth.login';
        $auditNote = $method === 'google'
            ? 'Login via Google OAuth terverifikasi OTP email.'
            : 'Pengguna login ke sistem terverifikasi OTP email.';
        AuditService::record($auditEvent, 'App\\Models\\User', (int) $user['id'], null, [
            'method'       => $method,
            'otp_verified' => true,
        ], $auditNote);

        redirect($target, 'success', self::greetingMessage($user));
    }

    public function resendOtp(Request $request): never
    {
        $pending = Session::get('login_otp_pending');
        if (!is_array($pending) || empty($pending['user_id'])) {
            redirect(route('login'), 'warning', 'Sesi verifikasi OTP tidak ditemukan. Silakan login kembali.');
        }

        $nowTs = time();
        $elapsed = $nowTs - (int) ($pending['last_sent_at'] ?? 0);
        if ($elapsed < self::OTP_RESEND_COOLDOWN) {
            $wait = self::OTP_RESEND_COOLDOWN - $elapsed;
            back('warning', "Tunggu {$wait} detik sebelum meminta kode OTP baru.");
        }

        $uid = (int) $pending['user_id'];
        $resendBucket = RateLimiter::bucketKey('login_otp_resend', (string) $uid);
        if (!RateLimiter::allow($resendBucket, 3, 600)) {
            back('error', 'Terlalu banyak permintaan kirim ulang OTP. Silakan coba lagi dalam beberapa menit.');
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nonce = bin2hex(random_bytes(16));
        $email = (string) $pending['email'];
        $name = (string) ($pending['name'] ?? 'Pengguna MyTender');
        $method = (string) ($pending['method'] ?? 'password');

        $res = self::sendOtpEmail($email, $name, $otp, $method);
        if (!$res['ok']) {
            log_app('error', "[LoginOTP] Gagal kirim ulang OTP ke {$email}: " . ($res['error'] ?? 'unknown'));
            back('error', 'Gagal mengirim ulang kode OTP. Silakan coba beberapa saat lagi.');
        }

        if (strtolower((string) config('app.env', 'production')) === 'local') {
            log_app('info', "[LoginOTP][LOCAL] Resend Email={$email} | OTP={$otp}");
        }

        $pending['nonce'] = $nonce;
        $pending['otp_hash'] = hash('sha256', $otp . '|' . $nonce);
        $pending['attempts'] = 0;
        $pending['expires_at'] = $nowTs + self::OTP_TTL_SECONDS;
        $pending['last_sent_at'] = $nowTs;
        Session::put('login_otp_pending', $pending);

        redirect(route('login.otp'), 'success', 'Kode OTP baru telah dikirim ke ' . self::maskEmail($email) . '.');
    }

    public function destroy(Request $request): never
    {
        $reason = $request->string('reason', '');
        Auth::logout();

        if ($reason === 'idle') {
            redirect(route('login'), 'error', 'Sesi login Anda berakhir otomatis karena tidak ada aktivitas. Silakan masuk kembali.');
        }
        redirect(route('login'), 'success', 'Anda telah keluar dari MyTender.');
    }

    public static function greetingMessage(array $user): string
    {
        $cleanName = trim((string) preg_replace('/\s*\([^)]*\)/', '', (string) ($user['name'] ?? '')));
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $cleanName));
        $isBrandOrGeneric = $cleanName === ''
            || str_contains($normalized, 'mytender')
            || in_array($normalized, ['admin', 'administrator'], true);

        $suffix = $isBrandOrGeneric ? '!' : ", {$cleanName}!";

        return match ((string) ($user['role'] ?? 'client')) {
            'admin'      => "Selamat datang di Panel Admin MyTender{$suffix}",
            'contractor' => "Selamat datang di Dashboard Kontraktor MyTender{$suffix}",
            default      => "Selamat datang di MyTender{$suffix}",
        };
    }

    /**
     * @return array{ok: bool, provider: string, message_id: ?string, error: ?string}
     */
    private static function sendOtpEmail(string $email, string $name, string $otp, string $method): array
    {
        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $methodText = $method === 'google' ? 'Google OAuth' : 'Email & Kata Sandi';
        $bodyHtml = "<p>Halo <strong>{$safeName}</strong>,</p>"
            . "<p>Kami menerima permintaan login ke akun MyTender Anda melalui <strong>{$methodText}</strong>. Masukkan kode OTP 6 digit berikut untuk melanjutkan:</p>"
            . '<div style="margin:20px 0;padding:16px 20px;background:#f8fafc;border:1px dashed #2563eb;border-radius:10px;text-align:center;">'
            . '<span style="font-family:Consolas,Monaco,monospace;font-size:30px;font-weight:800;letter-spacing:8px;color:#0f172a;">' . $otp . '</span>'
            . '</div>'
            . '<p style="font-size:13px;color:#475569;">Kode ini berlaku selama <strong>5 menit</strong> dan hanya dapat digunakan satu kali.</p>';

        $html = MailService::renderTemplate(
            'Kode OTP Verifikasi Login',
            $bodyHtml,
            null,
            null,
            'Demi keamanan akun, jangan bagikan kode OTP ini kepada siapa pun termasuk pihak yang mengatasnamakan MyTender. Abaikan email ini jika Anda tidak merasa melakukan login.'
        );
        $text = "Halo {$name},\n\nKode OTP login MyTender Anda ({$methodText}): {$otp}\nBerlaku selama 5 menit. Jangan bagikan kode ini kepada siapa pun.\n";

        return (new MailService())->send($email, $name, "Kode OTP Login MyTender: {$otp}", $html, $text);
    }

    private static function isOtpExemptEmail(string $email): bool
    {
        $normalized = strtolower(trim($email));
        $custom = trim((string) env_val('LOGIN_OTP_EXEMPT_EMAILS', ''));
        $list = $custom !== ''
            ? array_values(array_filter(array_map(
                static fn (string $item): string => strtolower(trim($item)),
                explode(',', $custom)
            )))
            : self::DEFAULT_OTP_EXEMPT_EMAILS;

        return in_array($normalized, $list, true);
    }

    private static function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        $len = strlen($local);
        if ($len <= 2) {
            return substr($local, 0, 1) . '***@' . $domain;
        }
        return substr($local, 0, 2) . str_repeat('*', max(2, min(6, $len - 2))) . substr($local, -1) . '@' . $domain;
    }
}
