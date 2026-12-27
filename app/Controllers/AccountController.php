<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;
use Core\Session;
use Core\Validator;

final class AccountController
{
    public function edit(Request $request): string
    {
        $user = (array) Auth::user();
        $db = db();
        $devices = $db->fetchAll(
            'SELECT * FROM user_login_devices WHERE user_id = ? ORDER BY logged_out_at IS NOT NULL ASC, last_active_at DESC LIMIT 20',
            [(int) $user['id']]
        );
        $currentToken = (string) Session::get('session_login_token', '');
        $clientProfile = $user['role'] === 'client'
            ? $db->fetch('SELECT * FROM client_profiles WHERE user_id = ? LIMIT 1', [(int) $user['id']])
            : null;

        return view('account.edit', compact('user', 'devices', 'currentToken', 'clientProfile'));
    }

    public function updateProfile(Request $request): never
    {
        $user = (array) Auth::user();
        $uid = (int) $user['id'];

        $input = $request->all();
        if (!empty($input['phone'])) {
            $input['phone'] = normalize_phone_id((string) $input['phone']);
        }
        $v = new Validator($input, [
            'name'         => 'required|string|min:3|max:150',
            'phone'        => "nullable|string|phone_id|max:20|unique:users,phone,{$uid}",
            'company_name' => 'nullable|string|max:150',
            'address'      => 'nullable|string|max:500',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $now = now_str();
        db()->update('users', [
            'name'                       => $data['name'],
            'phone'                      => $data['phone'] ?: null,
            'wa_notification_enabled'    => !empty($request->input('wa_notification_enabled')) ? 1 : 0,
            'email_notification_enabled' => !empty($request->input('email_notification_enabled')) ? 1 : 0,
            'updated_at'                 => $now,
        ], 'id = ?', [$uid]);

        if ($user['role'] === 'client') {
            $company = trim((string) ($data['company_name'] ?? ''));
            $address = trim((string) ($data['address'] ?? ''));
            $exists = db()->fetch('SELECT id FROM client_profiles WHERE user_id = ? LIMIT 1', [$uid]);
            if ($exists) {
                db()->update('client_profiles', [
                    'company_name' => $company ?: null,
                    'client_type'  => $company !== '' ? 'company' : 'individual',
                    'address'      => $address ?: null,
                    'updated_at'   => $now,
                ], 'user_id = ?', [$uid]);
            } else {
                db()->insert('client_profiles', [
                    'user_id'      => $uid,
                    'client_type'  => $company !== '' ? 'company' : 'individual',
                    'company_name' => $company ?: null,
                    'address'      => $address ?: null,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
            }
        }

        Auth::resetCache();
        redirect(route('account.edit'), 'success', 'Profil akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request): never
    {
        $user = (array) Auth::user();
        $uid = (int) $user['id'];
        $pwBucket = RateLimiter::bucketKey('account_pw_change', (string) $uid);
        if (RateLimiter::tooManyAttempts($pwBucket, 5)) {
            back('error', 'Terlalu banyak percobaan ubah kata sandi. Silakan tunggu 15 menit.');
        }

        $v = new Validator($request->all(), [
            'current_password' => 'required|string',
            'password'         => 'required|string|min:8|max:72|confirmed',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            back('error', $v->firstError());
        }

        if (!password_verify((string) $request->input('current_password'), (string) $user['password'])) {
            RateLimiter::hit($pwBucket, 900);
            Session::flashErrors(['current_password' => 'Kata sandi saat ini tidak sesuai.']);
            back('error', 'Kata sandi saat ini tidak sesuai.');
        }
        RateLimiter::clear($pwBucket);

        $now = now_str();
        db()->update('users', [
            'password'   => hash_password((string) $request->input('password')),
            'updated_at' => $now,
        ], 'id = ?', [$uid]);

        // Regenerasi ID sesi & cabut sesi perangkat lain setelah penggantian kata sandi
        Session::regenerate();
        $currentToken = (string) Session::get('session_login_token', '');
        if ($currentToken !== '') {
            db()->update('user_login_devices', ['session_id' => session_id(), 'updated_at' => $now], 'user_id = ? AND session_token = ?', [$uid, $currentToken]);
            db()->query(
                'UPDATE user_login_devices SET logged_out_at = ?, updated_at = ? WHERE user_id = ? AND logged_out_at IS NULL AND (session_token IS NULL OR session_token != ?)',
                [$now, $now, $uid, $currentToken]
            );
        }

        AuditService::record('account.password_updated', 'App\\Models\\User', $uid, null, null, 'Pengguna mengubah kata sandi dan sesi perangkat lain dicabut.');
        redirect(route('account.edit'), 'success', 'Kata sandi berhasil diperbarui.');
    }

    public function revokeDevice(Request $request, string $deviceId): never
    {
        $uid = (int) Auth::id();
        $device = db()->fetch('SELECT * FROM user_login_devices WHERE id = ? AND user_id = ? LIMIT 1', [(int) $deviceId, $uid]);
        if (!$device) {
            abort_http(404);
        }

        $now = now_str();
        db()->update('user_login_devices', ['logged_out_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $deviceId]);
        AuditService::record('auth.device_revoked', 'App\\Models\\User', $uid, null, ['device_id' => (int) $deviceId], 'Pengguna mencabut sesi perangkat.');

        $currentToken = (string) Session::get('session_login_token', '');
        if ($device['session_token'] === $currentToken) {
            Auth::logout();
            redirect(route('login'), 'info', 'Sesi pada perangkat ini telah diakhiri.');
        }

        redirect(route('account.edit') . '#perangkat-aktif', 'success', 'Sesi perangkat berhasil dikeluarkan.');
    }

    public function revokeOtherDevices(Request $request): never
    {
        $uid = (int) Auth::id();
        $currentToken = (string) Session::get('session_login_token', '');
        $now = now_str();
        db()->query(
            'UPDATE user_login_devices SET logged_out_at = ?, updated_at = ? WHERE user_id = ? AND logged_out_at IS NULL AND (session_token IS NULL OR session_token != ?)',
            [$now, $now, $uid, $currentToken]
        );
        AuditService::record('auth.other_devices_revoked', 'App\\Models\\User', $uid, null, null, 'Pengguna mengeluarkan seluruh sesi perangkat lain.');
        redirect(route('account.edit') . '#perangkat-aktif', 'success', 'Seluruh sesi perangkat lain telah dikeluarkan.');
    }
}
