<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AuditService;
use App\Services\NotificationService;
use Core\Request;
use Core\Validator;
use RuntimeException;

final class TenderController
{
    public function index(Request $request): string
    {
        $db = db();
        $status = (string) $request->query('status', 'all');
        $where = 'p.deleted_at IS NULL';
        $params = [];
        if ($status === 'published') {
            $where .= " AND t.status IN ('published','evaluation')";
        } elseif (in_array($status, ['draft', 'evaluation', 'awarded', 'failed', 'cancelled'], true)) {
            $where .= ' AND t.status = ?';
            $params[] = $status;
        }

        $tenders = $db->fetchAll(
            "SELECT t.*, p.code AS project_code, p.title, p.description, p.budget_ceiling, p.client_id,
                    u.name AS client_name, s.name AS specialization_name, r.name AS regency_name,
                    (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status != 'withdrawn') AS bids_total,
                    (SELECT id FROM contracts c WHERE c.project_id = p.id LIMIT 1) AS contract_id
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             JOIN users u ON u.id = p.client_id
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             WHERE {$where}
             ORDER BY FIELD(t.status, 'draft','published','evaluation','awarded','cancelled','failed'), t.id DESC",
            $params
        );

        $counts = [
            'draft'     => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.deleted_at IS NULL AND t.status = 'draft'", [], 0),
            'published' => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.deleted_at IS NULL AND t.status IN ('published','evaluation')", [], 0),
            'awarded'   => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.deleted_at IS NULL AND t.status = 'awarded'", [], 0),
            'failed'    => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.deleted_at IS NULL AND t.status = 'failed'", [], 0),
            'cancelled' => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.deleted_at IS NULL AND t.status = 'cancelled'", [], 0),
        ];

        return view('admin.tenders', compact('tenders', 'status', 'counts'));
    }

    public function approve(Request $request, string $tenderId): never
    {
        $db = db();
        $now = now_str();
        $approvedTender = null;

        try {
            $db->transaction(function () use ($db, $tenderId, $now, &$approvedTender): void {
                $tender = $db->fetch('SELECT t.*, p.client_id, p.title FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ? AND p.deleted_at IS NULL FOR UPDATE', [(int) $tenderId]);
                if (!$tender) {
                    throw new RuntimeException('Tender tidak ditemukan.');
                }
                if ((string) $tender['status'] !== 'draft') {
                    throw new RuntimeException('Hanya tender berstatus draf (menunggu persetujuan) yang dapat disetujui.');
                }
                if (!empty($tender['bid_deadline']) && strtotime((string) $tender['bid_deadline']) <= time()) {
                    throw new RuntimeException('Batas akhir penawaran (bid_deadline) tender ini sudah terlewat sehingga tidak dapat dipublikasikan.');
                }

                $db->update('tenders', ['status' => 'published', 'published_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $tenderId]);
                $db->update('projects', ['status' => 'procurement', 'updated_at' => $now], 'id = ?', [(int) $tender['project_id']]);

                AuditService::record('tender.approved', 'App\\Models\\Tender', (int) $tenderId, ['status' => 'draft'], ['status' => 'published'], "Tender {$tender['tender_number']} disetujui Admin.");
                $approvedTender = $tender;
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        (new NotificationService())->notifyUserById(
            (int) $approvedTender['client_id'],
            'tender.approved',
            'Tender Proyek Anda Disetujui & Dipublikasikan',
            "Tender {$approvedTender['title']} ({$approvedTender['tender_number']}) telah disetujui Admin dan tampil di Bursa Tender.",
            'App\\Models\\Tender',
            (int) $tenderId
        );

        redirect(route('admin.tenders.index'), 'success', "Tender {$approvedTender['tender_number']} berhasil disetujui dan dipublikasikan.");
    }

    public function reject(Request $request, string $tenderId): never
    {
        $v = new Validator($request->all(), ['reason' => 'required|string|min:5|max:1000']);
        if ($v->fails()) {
            back('error', 'Alasan penolakan wajib diisi minimal 5 karakter.');
        }

        $reason = (string) $v->validated()['reason'];
        $db = db();
        $now = now_str();
        $rejectedTender = null;

        try {
            $db->transaction(function () use ($db, $tenderId, $reason, $now, &$rejectedTender): void {
                $tender = $db->fetch('SELECT t.*, p.client_id, p.title FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ? AND p.deleted_at IS NULL FOR UPDATE', [(int) $tenderId]);
                if (!$tender) {
                    throw new RuntimeException('Tender tidak ditemukan.');
                }
                if ((string) $tender['status'] !== 'draft') {
                    throw new RuntimeException('Tender yang sudah disetujui atau sedang berjalan tidak dapat ditolak. Gunakan tombol Hapus bila melanggar ketentuan.');
                }

                $db->update('tenders', [
                    'status'        => 'cancelled',
                    'cancel_reason' => $reason,
                    'closed_at'     => $now,
                    'updated_at'    => $now,
                ], 'id = ?', [(int) $tenderId]);
                $db->update('projects', [
                    'status'        => 'cancelled',
                    'cancel_reason' => $reason,
                    'cancelled_at'  => $now,
                    'updated_at'    => $now,
                ], 'id = ?', [(int) $tender['project_id']]);

                AuditService::record('tender.rejected', 'App\\Models\\Tender', (int) $tenderId, ['status' => 'draft'], ['status' => 'cancelled', 'reason' => $reason], "Tender {$tender['tender_number']} ditolak Admin.");
                $rejectedTender = $tender;
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        (new NotificationService())->notifyUserById(
            (int) $rejectedTender['client_id'],
            'tender.rejected',
            'Pengajuan Tender Ditolak',
            "Tender {$rejectedTender['title']} tidak dapat dipublikasikan. Alasan: {$reason}",
            'App\\Models\\Tender',
            (int) $tenderId
        );

        redirect(route('admin.tenders.index'), 'success', "Tender {$rejectedTender['tender_number']} berhasil ditolak.");
    }

    public function destroy(Request $request, string $tenderId): never
    {
        $db = db();
        $now = now_str();
        $deletedTender = null;

        try {
            $db->transaction(function () use ($db, $tenderId, $now, &$deletedTender): void {
                $tender = $db->fetch('SELECT t.*, p.id AS pid, p.client_id, p.title FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ? AND p.deleted_at IS NULL FOR UPDATE', [(int) $tenderId]);
                if (!$tender) {
                    throw new RuntimeException('Tender tidak ditemukan.');
                }
                if ((string) $tender['status'] === 'awarded') {
                    throw new RuntimeException('Tender yang sudah ditetapkan pemenangnya tidak dapat dihapus.');
                }
                $hasContract = (int) $db->fetchValue('SELECT COUNT(*) FROM contracts WHERE project_id = ?', [(int) $tender['pid']], 0);
                if ($hasContract > 0) {
                    throw new RuntimeException('Tender yang sudah memiliki kontrak SPK tidak dapat dihapus.');
                }

                $db->query(
                    "UPDATE bids SET status = 'disqualified', evaluated_at = ?, updated_at = ? WHERE tender_id = ? AND status IN ('submitted', 'shortlisted', 'draft')",
                    [$now, $now, (int) $tenderId]
                );
                $db->update('tenders', [
                    'status'        => 'cancelled',
                    'cancel_reason' => 'Dihapus oleh Administrator',
                    'closed_at'     => $now,
                    'updated_at'    => $now,
                ], 'id = ?', [(int) $tenderId]);
                $db->update('projects', [
                    'status'        => 'cancelled',
                    'cancel_reason' => 'Dihapus oleh Administrator',
                    'cancelled_at'  => $now,
                    'deleted_at'    => $now,
                    'updated_at'    => $now,
                ], 'id = ?', [(int) $tender['pid']]);

                AuditService::record('tender.deleted', 'App\\Models\\Tender', (int) $tenderId, null, null, "Tender {$tender['tender_number']} dihapus oleh Admin.");
                $deletedTender = $tender;
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        if ($deletedTender) {
            (new NotificationService())->notifyUserById(
                (int) $deletedTender['client_id'],
                'tender.deleted',
                'Tender Dihapus oleh Administrator',
                "Tender {$deletedTender['title']} ({$deletedTender['tender_number']}) telah dihapus oleh Administrator.",
                'App\\Models\\Tender',
                (int) $tenderId
            );
        }

        redirect(route('admin.tenders.index'), 'success', 'Tender berhasil dihapus dari daftar.');
    }
}
