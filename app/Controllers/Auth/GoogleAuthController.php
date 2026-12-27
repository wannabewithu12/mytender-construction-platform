<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use App\Services\GoogleAuthService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;
use PDOException;
use RuntimeException;

final class GoogleAuthController
{
    public function redirect(Request $request): never
    {
        $svc = new GoogleAuthService();
        if (!$svc->isConfigured()) {
            redirect(route('login'), 'error', 'Google OAuth belum dikonfigurasi pada .env.');
        }

        $rawRole = $request->queryString('role', 'client');
        $role = in_array($rawRole, ['client', 'contractor'], true) ? $rawRole : 'client';
        $state = bin2hex(random_bytes(20));
        $pkce = $svc->generatePkce();

        Session::put('google_oauth_state', [
            'value'      => $state,
            'verifier'   => $pkce['verifier'],
            'created_at' => time(),
        ]);
        Session::put('google_oauth_role', $role);

        redirect($svc->buildAuthUrl($state, $pkce['challenge']));
    }

    public function callback(Request $request): never
    {
        $state = $request->queryString('state', '');
        $storedState = Session::get('google_oauth_state');
        Session::forget('google_oauth_state');

        $expectedState = is_array($storedState) ? (string) ($storedState['value'] ?? '') : '';
        $stateAge = is_array($storedState) ? (time() - (int) ($storedState['created_at'] ?? 0)) : 9999;
        $codeVerifier = is_array($storedState) ? (string) ($storedState['verifier'] ?? '') : '';

        if ($state === '' || $expectedState === '' || $stateAge > 600 || !hash_equals($expectedState, $state)) {
            redirect(route('login'), 'error', 'Sesi otorisasi Google tidak valid atau kedaluwarsa. Silakan coba lagi.');
        }

        $code = $request->queryString('code', '');
        if ($code === '') {
            redirect(route('login'), 'warning', 'Login dengan Google dibatalkan.');
        }

        $svc = new GoogleAuthService();
        try {
            $gUser = $svc->fetchUserFromCode($code, $codeVerifier !== '' ? $codeVerifier : null);
        } catch (RuntimeException $e) {
            redirect(route('login'), 'error', $e->getMessage());
        } catch (\Throwable $e) {
            log_app('error', 'Google OAuth callback error: ' . $e->getMessage());
            redirect(route('login'), 'error', 'Terjadi kendala saat menghubungkan ke Google OAuth. Silakan coba lagi.');
        }

        $db = db();
        $now = now_str();
        $allowAutoPromote = strtolower((string) config('app.env', 'production')) === 'local'
            || (bool) config('google.allow_admin_autopromote', false);
        $isAdminEmail = $allowAutoPromote && $svc->isAdminEmail($gUser['email']);

        // Cari berdasarkan google_id lebih dulu; hanya fallback ke email bila belum tertaut google_id berbeda
        $user = $db->fetch(
            'SELECT * FROM users WHERE google_id = ? AND deleted_at IS NULL LIMIT 1',
            [$gUser['google_id']]
        );
        if (!$user) {
            $user = $db->fetch(
                'SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1',
                [$gUser['email']]
            );
            if ($user && !empty($user['google_id']) && (string) $user['google_id'] !== $gUser['google_id']) {
                redirect(route('login'), 'error', 'Email ini sudah tertaut ke akun Google lain. Gunakan akun Google yang terdaftar.');
            }
        }
        if (!$user) {
            $deletedUser = $db->fetch(
                'SELECT id FROM users WHERE (google_id = ? OR email = ?) AND deleted_at IS NOT NULL LIMIT 1',
                [$gUser['google_id'], $gUser['email']]
            );
            if ($deletedUser) {
                redirect(route('login'), 'error', 'Akun yang terhubung dengan email Google ini telah dinonaktifkan/dihapus. Hubungi Admin MyTender bila membutuhkan bantuan.');
            }
        }

        if ($user) {
            if (empty($user['is_active']) || !empty($user['banned_at'])) {
                redirect(route('login'), 'error', Auth::banMessage($user));
            }
            $upd = ['updated_at' => $now];
            $wasPromotedAdmin = false;
            $linkedUnverified = false;
            if (empty($user['google_id'])) {
                $upd['google_id'] = $gUser['google_id'];
                if (empty($user['email_verified_at'])) {
                    // Netralkan potensi pre-registration hijack: rotasi sandi tak terverifikasi & cabut sesi lama
                    $upd['password'] = hash_password(bin2hex(random_bytes(24)));
                    $linkedUnverified = true;
                }
            }
            if (empty($user['email_verified_at'])) {
                $upd['email_verified_at'] = $now;
            }
            if ($isAdminEmail && $user['role'] !== 'admin') {
                $upd['role'] = 'admin';
                $wasPromotedAdmin = true;
            }
            $db->update('users', $upd, 'id = ?', [(int) $user['id']]);
            if ($linkedUnverified) {
                $db->update(
                    'user_login_devices',
                    ['logged_out_at' => $now, 'updated_at' => $now],
                    'user_id = ? AND logged_out_at IS NULL',
                    [(int) $user['id']]
                );
            }
            $user = (array) $db->fetch('SELECT * FROM users WHERE id = ?', [(int) $user['id']]);

            Auth::login($user, false);
            if ($wasPromotedAdmin) {
                AuditService::record('auth.google_admin_promoted', 'App\\Models\\User', (int) $user['id'], null, ['email' => $user['email']], 'Akun dinaikkan ke peran admin melalui whitelist Google OAuth.');
            }
            AuditService::record('auth.google_login', 'App\\Models\\User', (int) $user['id'], null, ['email' => $user['email']], 'Login via Google OAuth.');
            redirect(route('dashboard'), 'success', LoginController::greetingMessage($user));
        }

        // Jika email terdaftar pada whitelist Admin Google, langsung buat akun Admin
        if ($isAdminEmail) {
            try {
                $uid = $db->insert('users', [
                    'name'                       => $gUser['name'],
                    'email'                      => $gUser['email'],
                    'google_id'                  => $gUser['google_id'],
                    'password'                   => hash_password(bin2hex(random_bytes(24))),
                    'role'                       => 'admin',
                    'is_active'                  => 1,
                    'wa_notification_enabled'    => 1,
                    'email_notification_enabled' => 1,
                    'email_verified_at'          => $now,
                    'created_at'                 => $now,
                    'updated_at'                 => $now,
                ]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    redirect(route('login'), 'warning', 'Akun Google atau email ini sudah terdaftar. Silakan masuk kembali.');
                }
                throw $e;
            }
            $adminUser = (array) $db->fetch('SELECT * FROM users WHERE id = ?', [$uid]);
            Auth::login($adminUser, false);
            AuditService::record('auth.google_admin_created', 'App\\Models\\User', $uid, null, ['email' => $adminUser['email']], 'Akun admin dibuat melalui whitelist Google OAuth.');
            redirect(route('admin.dashboard'), 'success', LoginController::greetingMessage($adminUser));
        }

        // Pengguna baru -> arahkan ke form lengkapi peran (Klien / Kontraktor), kedaluwarsa 15 menit
        $gUser['created_at'] = time();
        Session::put('google_pending_user', $gUser);
        redirect(route('auth.google.complete'));
    }

    public function showCompleteForm(Request $request): string
    {
        $pending = Session::get('google_pending_user');
        if (!is_array($pending) || (time() - (int) ($pending['created_at'] ?? 0)) > 900) {
            Session::forget('google_pending_user');
            Session::forget('google_oauth_role');
            redirect(route('login'), 'warning', 'Sesi pendaftaran Google telah berakhir. Silakan ulangi login Google.');
        }
        $defaultRole = (string) Session::get('google_oauth_role', 'client');
        return view('auth.google-complete', compact('pending', 'defaultRole'));
    }

    public function completeRegistration(Request $request): never
    {
        $pending = Session::get('google_pending_user');
        if (!is_array($pending) || (time() - (int) ($pending['created_at'] ?? 0)) > 900) {
            Session::forget('google_pending_user');
            Session::forget('google_oauth_role');
            redirect(route('login'), 'warning', 'Sesi pendaftaran Google telah berakhir. Silakan ulangi login Google.');
        }

        $input = $request->all();
        if (!empty($input['phone'])) {
            $input['phone'] = normalize_phone_id((string) $input['phone']);
        }
        $v = new Validator($input, [
            'role'         => 'required|in:client,contractor',
            'name'         => 'required|string|min:3|max:150',
            'phone'        => 'nullable|string|phone_id|max:20|unique:users,phone',
            'company_name' => 'nullable|string|max:150',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        if (empty($request->input('terms'))) {
            Session::flashErrors(['terms' => 'Anda wajib menyetujui Ketentuan Penggunaan & Kebijakan Privasi.']);
            Session::flashInput($request->all());
            back('error', 'Anda wajib menyetujui Ketentuan Penggunaan & Kebijakan Privasi.');
        }

        $data = $v->validated();
        $db = db();
        $now = now_str();

        try {
            $uid = $db->transaction(function () use ($db, $data, $pending, $now): int {
                $dup = $db->fetch(
                    'SELECT id FROM users WHERE email = ? OR google_id = ? LIMIT 1 FOR UPDATE',
                    [$pending['email'], $pending['google_id']]
                );
                if ($dup) {
                    throw new RuntimeException('Akun Google atau email ini sudah terdaftar. Silakan masuk.');
                }

                $id = $db->insert('users', [
                    'name'                       => $data['name'],
                    'email'                      => $pending['email'],
                    'google_id'                  => $pending['google_id'],
                    'phone'                      => $data['phone'] ?: null,
                    'password'                   => hash_password(bin2hex(random_bytes(24))),
                    'role'                       => $data['role'],
                    'is_active'                  => 1,
                    'wa_notification_enabled'    => 1,
                    'email_notification_enabled' => 1,
                    'email_verified_at'          => $now,
                    'created_at'                 => $now,
                    'updated_at'                 => $now,
                ]);

                if ($data['role'] === 'contractor') {
                    $company = trim((string) ($data['company_name'] ?: $data['name']));
                    $db->insert('contractor_profiles', [
                        'user_id'                  => $id,
                        'company_name'             => $company,
                        'slug'                     => slugify($company) . '-' . strtolower(rand_alnum(6)),
                        'business_entity'          => 'CV',
                        'verification_status'      => 'unverified',
                        'rating_avg'               => 0.00,
                        'rating_count'             => 0,
                        'completed_projects_count' => 0,
                        'created_at'               => $now,
                        'updated_at'               => $now,
                    ]);
                } else {
                    $db->insert('client_profiles', [
                        'user_id'      => $id,
                        'client_type'  => !empty($data['company_name']) ? 'company' : 'individual',
                        'company_name' => $data['company_name'] ?: null,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                }
                return $id;
            });
        } catch (RuntimeException $e) {
            Session::forget('google_pending_user');
            Session::forget('google_oauth_role');
            redirect(route('login'), 'warning', $e->getMessage());
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Session::flashInput($request->all());
                Session::flashErrors(['phone' => 'Nomor telepon atau data akun sudah digunakan.']);
                back('error', 'Nomor telepon atau data akun sudah digunakan.');
            }
            throw $e;
        }

        Session::forget('google_pending_user');
        Session::forget('google_oauth_role');
        $user = (array) $db->fetch('SELECT * FROM users WHERE id = ?', [$uid]);
        Auth::login($user, false);
        AuditService::record('auth.google_register', 'App\\Models\\User', $uid, null, ['role' => $user['role'], 'email' => $user['email']], 'Pendaftaran akun baru via Google OAuth.');

        redirect(route('dashboard'), 'success', LoginController::greetingMessage($user));
    }
}
