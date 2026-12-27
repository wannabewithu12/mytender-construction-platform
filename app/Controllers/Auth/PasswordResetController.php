<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use App\Services\MailService;
use Core\RateLimiter;
use Core\Request;
use Core\Session;
use Core\Validator;
use RuntimeException;

final class PasswordResetController
{
    public function showForgotForm(Request $request): string
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): never
    {
        $ipBucket = RateLimiter::bucketKey('pw_reset_ip', $request->ip());
        if (!RateLimiter::allow($ipBucket, 5, 900)) {
            back('error', 'Terlalu banyak permintaan reset sandi dari jaringan Anda. Coba lagi dalam 15 menit.');
        }

        $v = new Validator($request->all(), ['email' => 'required|email']);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $email = strtolower($v->validated()['email']);
        $emailBucket = RateLimiter::bucketKey('pw_reset_email', $email);
        if (!RateLimiter::allow($emailBucket, 3, 900)) {
            // Kembalikan pesan generik agar tidak membocorkan status email terdaftar
            redirect(route('password.request'), 'success', 'Jika email terdaftar dan aktif, tautan reset kata sandi telah dikirimkan ke inbox Anda.');
        }

        $db = db();
        $user = $db->fetch(
            'SELECT id, email, name, role FROM users WHERE email = ? AND is_active = 1 AND banned_at IS NULL AND deleted_at IS NULL LIMIT 1',
            [$email]
        );

        if ($user) {
            $plainToken = bin2hex(random_bytes(32));
            $hashed = hash('sha256', $plainToken);
            $now = now_str();

            $db->transaction(function () use ($db, $email, $hashed, $now): void {
                $db->delete('password_reset_tokens', 'email = ?', [$email]);
                $db->insert('password_reset_tokens', [
                    'email'      => $email,
                    'token'      => $hashed,
                    'created_at' => $now,
                ]);
            });

            // Bangun URL kanonik dari APP_URL (bukan header Host) lalu kirim via MailService
            $resetUrl = full_url('/reset-sandi/' . $plainToken) . '?email=' . rawurlencode($email);
            $safeName = htmlspecialchars((string) $user['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = MailService::renderTemplate(
                'Permintaan Reset Kata Sandi',
                "<p>Halo <strong>{$safeName}</strong>,</p><p>Kami menerima permintaan untuk mengatur ulang kata sandi akun MyTender Anda. Klik tombol di bawah ini untuk membuat kata sandi baru.</p>",
                'Atur Ulang Kata Sandi',
                $resetUrl,
                'Tautan ini hanya berlaku selama 30 menit dan hanya dapat digunakan satu kali. Jika Anda tidak meminta reset kata sandi, abaikan email ini.'
            );
            $text = "Halo {$user['name']},\n\nAtur ulang kata sandi akun MyTender Anda melalui tautan berikut (berlaku 30 menit):\n{$resetUrl}\n";
            $mailRes = (new MailService())->send($email, (string) $user['name'], 'Reset Kata Sandi — MyTender', $html, $text);
            unset($resetUrl);

            log_app(
                $mailRes['ok'] ? 'info' : 'warning',
                "[Password Reset] Token reset sandi untuk {$email} | provider={$mailRes['provider']} | ok=" . ($mailRes['ok'] ? '1' : '0')
            );
            AuditService::record(
                'auth.password_reset_requested',
                'App\\Models\\User',
                (int) $user['id'],
                null,
                ['provider' => $mailRes['provider'], 'delivered' => $mailRes['ok']],
                'Permintaan tautan reset kata sandi.',
                (int) $user['id'],
                (string) $user['role']
            );
        }

        redirect(route('password.request'), 'success', 'Jika email terdaftar dan aktif, tautan reset kata sandi telah dikirimkan ke inbox Anda.');
    }

    public function showResetForm(Request $request, string $token): never
    {
        // Pola PRG: simpan token & email ke sesi lalu redirect 302 ke /reset-sandi agar token tidak tertinggal di URL/history
        Session::put('_pw_reset_ctx', [
            'token' => trim($token),
            'email' => $request->queryString('email', ''),
        ]);
        redirect(route('password.reset.form'));
    }

    public function showResetFormClean(Request $request): string
    {
        $ctx = Session::get('_pw_reset_ctx');
        if (!is_array($ctx) || empty($ctx['token'])) {
            redirect(route('password.request'), 'warning', 'Silakan buka tautan reset kata sandi dari email Anda terlebih dahulu.');
        }
        $token = (string) $ctx['token'];
        $email = (string) ($ctx['email'] ?? '');
        return view('auth.reset-password', compact('token', 'email'));
    }

    public function reset(Request $request): never
    {
        $ipBucket = RateLimiter::bucketKey('pw_reset_submit_ip', $request->ip());
        if (!RateLimiter::allow($ipBucket, 5, 900)) {
            back('error', 'Terlalu banyak percobaan reset sandi. Silakan tunggu 15 menit.');
        }

        $v = new Validator($request->all(), [
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $email = strtolower($data['email']);
        $emailBucket = RateLimiter::bucketKey('pw_reset_submit_email', $email);
        if (!RateLimiter::allow($emailBucket, 5, 900)) {
            back('error', 'Terlalu banyak percobaan reset sandi untuk email ini. Silakan tunggu 15 menit.');
        }
        $db = db();
        $now = now_str();
        $tokenHash = hash('sha256', (string) $data['token']);

        try {
            $db->transaction(function () use ($db, $email, $tokenHash, $data, $now): void {
                $row = $db->fetch('SELECT * FROM password_reset_tokens WHERE email = ? FOR UPDATE', [$email]);
                if (!$row || !hash_equals((string) $row['token'], $tokenHash)) {
                    throw new RuntimeException('Token reset kata sandi tidak valid atau sudah digunakan.');
                }

                if (strtotime((string) $row['created_at']) < (time() - 1800)) {
                    $db->delete('password_reset_tokens', 'email = ?', [$email]);
                    throw new RuntimeException('Token reset kata sandi sudah kedaluwarsa (lebih dari 30 menit).');
                }

                $user = $db->fetch(
                    'SELECT id, role FROM users WHERE email = ? AND is_active = 1 AND banned_at IS NULL AND deleted_at IS NULL FOR UPDATE',
                    [$email]
                );
                if (!$user) {
                    $db->delete('password_reset_tokens', 'email = ?', [$email]);
                    throw new RuntimeException('Akun tidak aktif atau tidak ditemukan.');
                }

                $db->update('users', [
                    'password'   => hash_password((string) $data['password']),
                    'updated_at' => $now,
                ], 'id = ?', [(int) $user['id']]);
                $db->delete('password_reset_tokens', 'email = ?', [$email]);

                // Cabut seluruh sesi perangkat aktif agar sesi lama tidak dapat digunakan kembali
                $db->update(
                    'user_login_devices',
                    ['logged_out_at' => $now, 'updated_at' => $now],
                    'user_id = ? AND logged_out_at IS NULL',
                    [(int) $user['id']]
                );

                AuditService::record(
                    'auth.password_reset',
                    'App\\Models\\User',
                    (int) $user['id'],
                    null,
                    null,
                    'Kata sandi diperbarui melalui tautan reset dan seluruh sesi lama dicabut.',
                    (int) $user['id'],
                    (string) $user['role']
                );
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        Session::forget('_pw_reset_ctx');
        redirect(route('login'), 'success', 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.');
    }
}
