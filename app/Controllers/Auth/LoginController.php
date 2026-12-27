<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;
use Core\Session;
use Core\Validator;

final class LoginController
{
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
        Auth::login($user, $remember);

        AuditService::record('auth.login', 'App\\Models\\User', (int) $user['id'], null, [
            'method' => 'password',
        ], 'Pengguna login ke sistem.');

        $greeting = self::greetingMessage($user);
        $intended = (string) Session::get('url_intended', '');
        Session::forget('url_intended');
        $isSafeIntended = $intended !== ''
            && str_starts_with($intended, '/')
            && !str_starts_with($intended, '//')
            && !str_starts_with($intended, '/\\');
        $target = $isSafeIntended ? $intended : route('dashboard');

        redirect($target, 'success', $greeting);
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
}
