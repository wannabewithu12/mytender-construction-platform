<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Services\AuditService;
use Core\Auth;
use Core\RateLimiter;
use Core\Request;
use Core\Session;
use Core\Validator;
use PDOException;

final class RegisterController
{
    public function create(Request $request): string
    {
        $rawRole = $request->queryString('role', 'client');
        $defaultRole = in_array($rawRole, ['client', 'contractor'], true) ? $rawRole : 'client';
        return view('auth.register', compact('defaultRole'));
    }

    public function store(Request $request): never
    {
        $regBucket = RateLimiter::bucketKey('register_ip', $request->ip());
        if (!RateLimiter::allow($regBucket, 5, 3600)) {
            Session::flashInput($request->all());
            back('error', 'Terlalu banyak pendaftaran dari jaringan Anda. Silakan coba lagi dalam 1 jam.');
        }

        $input = $request->all();
        if (!empty($input['phone'])) {
            $input['phone'] = normalize_phone_id((string) $input['phone']);
        }
        $v = new Validator($input, [
            'role'                => 'required|in:client,contractor',
            'name'                => 'required|string|min:3|max:150',
            'email'               => 'required|email|max:191|unique:users,email',
            'phone'               => 'nullable|string|phone_id|max:20|unique:users,phone',
            'company_name'        => 'nullable|string|max:150',
            'business_entity'     => 'nullable|in:PT,CV,UD,Koperasi,Perorangan',
            'client_type'         => 'nullable|in:individual,company',
            'client_company_name' => 'nullable|string|max:150',
            'password'            => 'required|string|min:8|max:72|confirmed',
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
        $userId = 0;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $userId = $db->transaction(function () use ($db, $data, $now): int {
                    $uid = $db->insert('users', [
                        'name'                       => $data['name'],
                        'email'                      => strtolower($data['email']),
                        'phone'                      => $data['phone'] ?: null,
                        'password'                   => hash_password((string) $data['password']),
                        'role'                       => $data['role'],
                        'is_active'                  => 1,
                        'wa_notification_enabled'    => 1,
                        'email_notification_enabled' => 1,
                        'created_at'                 => $now,
                        'updated_at'                 => $now,
                    ]);

                    if ($data['role'] === 'contractor') {
                        $company = trim((string) ($data['company_name'] ?: $data['name']));
                        $entity = in_array((string) ($data['business_entity'] ?? ''), ['PT', 'CV', 'UD', 'Koperasi', 'Perorangan'], true)
                            ? (string) $data['business_entity']
                            : 'CV';
                        $db->insert('contractor_profiles', [
                            'user_id'                  => $uid,
                            'company_name'             => $company,
                            'slug'                     => slugify($company) . '-' . strtolower(rand_alnum(6)),
                            'business_entity'          => $entity,
                            'verification_status'      => 'unverified',
                            'rating_avg'               => 0.00,
                            'rating_count'             => 0,
                            'completed_projects_count' => 0,
                            'created_at'               => $now,
                            'updated_at'               => $now,
                        ]);
                    } else {
                        $clientCompany = trim((string) ($data['client_company_name'] ?: ($data['company_name'] ?? '')));
                        $clientType = in_array((string) ($data['client_type'] ?? ''), ['individual', 'company'], true)
                            ? (string) $data['client_type']
                            : ($clientCompany !== '' ? 'company' : 'individual');
                        $db->insert('client_profiles', [
                            'user_id'      => $uid,
                            'client_type'  => $clientType,
                            'company_name' => $clientType === 'company' ? ($clientCompany ?: null) : null,
                            'created_at'   => $now,
                            'updated_at'   => $now,
                        ]);
                    }

                    return $uid;
                });
                break;
            } catch (PDOException $e) {
                $isDuplicate = $e->getCode() === '23000';
                $msgText = $e->getMessage();
                if ($isDuplicate && str_contains($msgText, 'slug') && $attempt < 2) {
                    continue;
                }
                if ($isDuplicate) {
                    Session::flashInput($request->all());
                    Session::flashErrors(['email' => 'Email atau nomor telepon sudah terdaftar.']);
                    back('error', 'Email atau nomor telepon sudah terdaftar.');
                }
                throw $e;
            }
        }

        $user = (array) $db->fetch('SELECT * FROM users WHERE id = ?', [$userId]);
        Auth::login($user, false);
        AuditService::record('auth.register', 'App\\Models\\User', $userId, null, ['role' => $data['role']], 'Pendaftaran akun baru.');

        // Kirim tautan verifikasi email (wajib diverifikasi sebelum buat tender/bid/booking)
        $mailRes = EmailVerificationController::issueAndSend($userId, (string) $user['name'], (string) $user['email']);

        if (empty($mailRes['ok'])) {
            redirect(
                route('dashboard'),
                'warning',
                'Pendaftaran berhasil, namun email verifikasi belum dapat terkirim saat ini. Silakan klik tombol "Kirim Ulang Email" pada banner di atas beberapa saat lagi.'
            );
        }

        $msg = $data['role'] === 'contractor'
            ? 'Pendaftaran berhasil! Silakan verifikasi email Anda melalui tautan yang dikirim ke inbox, lalu lengkapi profil dan unggah legalitas.'
            : 'Pendaftaran berhasil! Silakan verifikasi email Anda melalui tautan yang dikirim ke inbox sebelum membuat tender atau booking.';

        redirect(route('dashboard'), 'success', $msg);
    }
}
