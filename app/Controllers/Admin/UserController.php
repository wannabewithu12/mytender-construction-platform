<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AuditService;
use Core\Auth;
use Core\Request;

final class UserController
{
    public function index(Request $request): string
    {
        $db = db();
        $role = (string) $request->query('role', 'all');
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $where = ['u.deleted_at IS NULL'];
        $params = [];
        if (in_array($role, ['client', 'contractor', 'admin'], true)) {
            $where[] = 'u.role = ?';
            $params[] = $role;
        }
        if ($status === 'active') {
            $where[] = 'u.is_active = 1 AND u.banned_at IS NULL';
        } elseif ($status === 'banned') {
            $where[] = '(u.is_active = 0 OR u.banned_at IS NOT NULL)';
        }
        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            $like = "%{$escaped}%";
            array_push($params, $like, $like, $like);
        }

        $users = $db->fetchAll(
            'SELECT u.*, cp.company_name, cp.verification_status, ub.name AS banned_by_name
             FROM users u
             LEFT JOIN contractor_profiles cp ON cp.user_id = u.id
             LEFT JOIN users ub ON ub.id = u.banned_by
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY u.id DESC',
            $params
        );

        $counts = [
            'total'      => (int) $db->fetchValue('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL', [], 0),
            'client'     => (int) $db->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'client' AND deleted_at IS NULL", [], 0),
            'contractor' => (int) $db->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'contractor' AND deleted_at IS NULL", [], 0),
            'banned'     => (int) $db->fetchValue('SELECT COUNT(*) FROM users WHERE (is_active = 0 OR banned_at IS NOT NULL) AND deleted_at IS NULL', [], 0),
        ];

        return view('admin.users', compact('users', 'role', 'q', 'status', 'counts'));
    }

    public function toggleStatus(Request $request, string $userId): never
    {
        $db = db();
        $target = $db->fetch('SELECT * FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1', [(int) $userId]);
        if (!$target) {
            abort_http(404);
        }
        $adminId = (int) Auth::id();
        if ((int) $target['id'] === $adminId) {
            back('error', 'Anda tidak dapat memblokir akun Anda sendiri.');
        }
        if ((string) $target['role'] === 'admin') {
            back('error', 'Akun sesama Administrator tidak dapat diblokir melalui panel ini.');
        }

        $currentlyActive = !empty($target['is_active']) && empty($target['banned_at']);
        $now = now_str();

        if ($currentlyActive) {
            $reason = $request->string('ban_reason', '');
            if ($reason === '') {
                back('error', 'Alasan pemblokiran (ban) wajib diisi.');
            }
            if (mb_strlen($reason) > 1000) {
                back('error', 'Alasan pemblokiran maksimal 1.000 karakter.');
            }
            $db->transaction(function () use ($db, $userId, $adminId, $reason, $now, $target): void {
                $db->update('users', [
                    'is_active'      => 0,
                    'banned_at'      => $now,
                    'banned_by'      => $adminId,
                    'ban_reason'     => $reason,
                    'remember_token' => null,
                    'updated_at'     => $now,
                ], 'id = ?', [(int) $userId]);

                // Cabut seluruh sesi perangkat aktif & suspend profil kontraktor (kecuali yang sudah rejected/unverified)
                $db->update('user_login_devices', ['logged_out_at' => $now, 'updated_at' => $now], 'user_id = ? AND logged_out_at IS NULL', [(int) $userId]);
                if ($target['role'] === 'contractor') {
                    $db->query(
                        "UPDATE contractor_profiles SET verification_status = 'suspended', updated_at = ? WHERE user_id = ? AND verification_status IN ('verified', 'pending')",
                        [$now, (int) $userId]
                    );
                }

                AuditService::record('user.banned', 'App\\Models\\User', (int) $userId, ['is_active' => 1], ['is_active' => 0, 'ban_reason' => $reason], "Akun {$target['email']} diblokir Admin.");
            });
            redirect(route('admin.users.index'), 'success', "Akun {$target['name']} berhasil diblokir (banned) dan seluruh sesinya telah dicabut.");
        } else {
            $db->transaction(function () use ($db, $userId, $now, $target): void {
                $db->update('users', [
                    'is_active'  => 1,
                    'banned_at'  => null,
                    'banned_by'  => null,
                    'ban_reason' => null,
                    'updated_at' => $now,
                ], 'id = ?', [(int) $userId]);
                if ($target['role'] === 'contractor') {
                    // Jangan otomatis mengaktifkan kembali kontraktor yang disuspend secara legal (memiliki rejection_reason)
                    $cp = $db->fetch('SELECT id, verified_at, rejection_reason, verification_status FROM contractor_profiles WHERE user_id = ? LIMIT 1 FOR UPDATE', [(int) $userId]);
                    if ($cp && (string) $cp['verification_status'] === 'suspended') {
                        if (!empty($cp['rejection_reason'])) {
                            // Tetap suspended hingga Admin meninjau ulang di modul Verifikasi
                            $restored = 'suspended';
                        } elseif (!empty($cp['verified_at'])) {
                            $restored = 'verified';
                        } else {
                            $hasDocs = (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_documents WHERE contractor_profile_id = ? AND status IN ('pending','approved')", [(int) $cp['id']], 0);
                            $restored = $hasDocs > 0 ? 'pending' : 'unverified';
                        }
                        if ($restored !== (string) $cp['verification_status']) {
                            $db->update('contractor_profiles', ['verification_status' => $restored, 'updated_at' => $now], 'id = ?', [(int) $cp['id']]);
                        }
                    }
                }

                AuditService::record('user.unbanned', 'App\\Models\\User', (int) $userId, ['is_active' => 0], ['is_active' => 1], "Pemblokiran akun {$target['email']} dicabut Admin.");
            });
            redirect(route('admin.users.index'), 'success', "Pemblokiran akun {$target['name']} berhasil dicabut (aktif kembali).");
        }
    }
}
