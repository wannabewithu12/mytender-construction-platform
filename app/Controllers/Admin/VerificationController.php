<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AuditService;
use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Response;
use Core\Session;
use Core\Validator;

final class VerificationController
{
    public function index(Request $request): string
    {
        $db = db();
        $status = (string) $request->query('status', 'pending');
        $allowed = ['pending', 'verified', 'rejected', 'unverified', 'suspended', 'all'];
        if (!in_array($status, $allowed, true)) {
            $status = 'pending';
        }

        $where = 'cp.deleted_at IS NULL AND u.deleted_at IS NULL';
        $params = [];
        if ($status !== 'all') {
            $where .= ' AND cp.verification_status = ?';
            $params[] = $status;
        }

        $contractors = $db->fetchAll(
            "SELECT cp.*, u.name AS owner_name, u.email, u.phone, r.name AS regency_name
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN regencies r ON r.id = cp.regency_id
             WHERE {$where}
             ORDER BY FIELD(cp.verification_status, 'pending','unverified','rejected','verified','suspended'), cp.id DESC",
            $params
        );

        foreach ($contractors as &$c) {
            $c['documents'] = $db->fetchAll('SELECT * FROM contractor_documents WHERE contractor_profile_id = ? ORDER BY id DESC', [(int) $c['id']]);
        }
        unset($c);

        return view('admin.verification', compact('contractors', 'status'));
    }

    public function decide(Request $request, string $contractorId): never
    {
        $db = db();
        $cp = $db->fetch(
            'SELECT cp.*, u.is_active AS user_is_active, u.banned_at AS user_banned_at
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             WHERE cp.id = ? AND cp.deleted_at IS NULL AND u.deleted_at IS NULL LIMIT 1',
            [(int) $contractorId]
        );
        if (!$cp) {
            abort_http(404);
        }

        $v = new Validator($request->all(), [
            'decision'         => 'required|in:verified,rejected,suspended',
            'rejection_reason' => 'nullable|string|max:1000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            back('error', $v->firstError());
        }

        $decision = (string) $v->validated()['decision'];
        $reason = trim((string) ($v->validated()['rejection_reason'] ?? ''));
        if (in_array($decision, ['rejected', 'suspended'], true) && $reason === '') {
            back('error', 'Alasan wajib diisi saat menolak atau menangguhkan verifikasi kontraktor.');
        }

        if ($decision === 'verified') {
            if (empty($cp['user_is_active']) || !empty($cp['user_banned_at'])) {
                back('error', 'Akun pengguna kontraktor sedang diblokir/nonaktif sehingga tidak dapat diverifikasi.');
            }
            $validDocCount = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM contractor_documents
                 WHERE contractor_profile_id = ?
                   AND status IN ('pending', 'approved')
                   AND (expires_at IS NULL OR expires_at >= CURDATE())",
                [(int) $contractorId],
                0
            );
            if ($validDocCount === 0) {
                back('error', 'Kontraktor harus memiliki minimal 1 dokumen legalitas aktif (belum kedaluwarsa & tidak ditolak) sebelum dapat diverifikasi.');
            }
        }

        $now = now_str();
        $adminId = (int) Auth::id();
        $db->transaction(function () use ($db, $cp, $contractorId, $decision, $reason, $now, $adminId): void {
            $db->fetch('SELECT id FROM contractor_profiles WHERE id = ? FOR UPDATE', [(int) $contractorId]);
            $db->update('contractor_profiles', [
                'verification_status' => $decision,
                'verified_at'         => $decision === 'verified' ? $now : ($decision === 'rejected' ? null : $cp['verified_at']),
                'verified_by'         => $adminId,
                'rejection_reason'    => $decision === 'verified' ? null : ($reason ?: $cp['rejection_reason']),
                'updated_at'          => $now,
            ], 'id = ?', [(int) $contractorId]);

            if ($decision === 'verified') {
                $db->update('contractor_documents', [
                    'status'       => 'approved',
                    'reviewed_by'  => $adminId,
                    'reviewed_at'  => $now,
                    'review_notes' => null,
                    'updated_at'   => $now,
                ], "contractor_profile_id = ? AND status = 'pending' AND (expires_at IS NULL OR expires_at >= CURDATE())", [(int) $contractorId]);
            } elseif ($decision === 'rejected') {
                $db->update('contractor_documents', [
                    'status'       => 'rejected',
                    'reviewed_by'  => $adminId,
                    'reviewed_at'  => $now,
                    'review_notes' => $reason ?: null,
                    'updated_at'   => $now,
                ], "contractor_profile_id = ? AND status = 'pending'", [(int) $contractorId]);
            }

            AuditService::record('contractor.verification_' . $decision, 'App\\Models\\ContractorProfile', (int) $contractorId, [
                'verification_status' => $cp['verification_status'],
            ], [
                'verification_status' => $decision,
                'rejection_reason'    => $reason ?: null,
            ], "Admin menetapkan status verifikasi {$cp['company_name']} menjadi {$decision}.");
        });

        (new NotificationService())->notifyUserById(
            (int) $cp['user_id'],
            'contractor.' . $decision,
            $decision === 'verified' ? 'Verifikasi Legalitas Disetujui!' : 'Pembaruan Status Verifikasi Kontraktor',
            $decision === 'verified'
                ? "Selamat! Akun {$cp['company_name']} telah terverifikasi dan kini dapat mengikuti Open Tender serta menerima Direct Booking."
                : "Status verifikasi {$cp['company_name']} diubah menjadi {$decision}. Catatan: {$reason}",
            'App\\Models\\ContractorProfile',
            (int) $contractorId
        );

        redirect(route('admin.verification.index'), 'success', "Status verifikasi {$cp['company_name']} berhasil diubah menjadi " . strtoupper($decision) . '.');
    }

    public function downloadDocument(Request $request, string $docId): never
    {
        $doc = db()->fetch(
            'SELECT cd.*, cp.user_id FROM contractor_documents cd JOIN contractor_profiles cp ON cp.id = cd.contractor_profile_id WHERE cd.id = ? LIMIT 1',
            [(int) $docId]
        );
        if (!$doc) {
            abort_http(404);
        }
        $uid = (int) Auth::id();
        if (!Auth::isAdmin() && (int) $doc['user_id'] !== $uid) {
            abort_http(403, 'Anda tidak berwenang mengunduh dokumen legalitas ini.');
        }

        Response::download(private_file_path((string) $doc['file_path']), (string) ($doc['original_name'] ?: basename((string) $doc['file_path'])), false);
    }
}
