<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;

final class BidController
{
    public function index(Request $request): string
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $bids = db()->fetchAll(
            'SELECT b.*, t.id AS tender_id, t.tender_number, t.status AS tender_status, t.bid_deadline,
                    p.code AS project_code, p.title AS project_title, p.budget_ceiling,
                    c.contract_number
             FROM bids b
             JOIN tenders t ON t.id = b.tender_id
             JOIN projects p ON p.id = t.project_id
             LEFT JOIN contracts c ON c.bid_id = b.id
             WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL
             ORDER BY b.id DESC',
            [(int) $profile['id']]
        );
        return view('kontraktor.bids', compact('profile', 'bids'));
    }

    public function store(Request $request, string $tenderId): never
    {
        if (empty(Auth::user()['email_verified_at'])) {
            back('error', 'Verifikasi alamat email Anda terlebih dahulu sebelum mengirim penawaran tender.');
        }

        $profile = Auth::contractorProfile();
        if (!$profile || $profile['verification_status'] !== 'verified') {
            back('error', 'Akun kontraktor Anda harus berstatus Terverifikasi oleh Admin sebelum dapat mengajukan penawaran (BR-01).');
        }

        $v = new Validator($request->all(), [
            'offered_price'    => 'required|numeric|min:1000000|max:999999999999',
            'duration_days'    => 'required|integer|min:7|max:1095',
            'warranty_days'    => 'required|integer|min:0|max:365',
            'proposal_summary' => 'required|string|min:5|max:3000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $fileErr = Validator::validateFile($request->file('rab_file'), ['pdf', 'xlsx', 'xls'], 10240, false);
        if ($fileErr !== null) {
            back('error', $fileErr);
        }

        $data = $v->validated();
        $db = db();
        $now = now_str();
        $cid = (int) $profile['id'];
        $tender = null;
        $storedRab = null;

        try {
            $bidId = $db->transaction(function () use ($db, $request, $tenderId, $data, $now, $cid, $profile, &$tender, &$storedRab): int {
                $tender = $db->fetch(
                    'SELECT t.*, p.id AS proj_id, p.code AS proj_code, p.client_id, p.title AS proj_title
                     FROM tenders t JOIN projects p ON p.id = t.project_id
                     WHERE t.id = ? AND p.deleted_at IS NULL FOR UPDATE',
                    [(int) $tenderId]
                );
                if (!$tender || (string) $tender['status'] !== 'published') {
                    throw new \RuntimeException('Tender ini sudah ditutup atau belum dipublikasikan.');
                }
                if (strtotime((string) $tender['bid_deadline']) <= time()) {
                    throw new \RuntimeException('Batas waktu pengajuan penawaran untuk tender ini telah berakhir.');
                }
                if (!empty($tender['min_contractor_rating']) && (float) ($profile['rating_avg'] ?? 0) < (float) $tender['min_contractor_rating']) {
                    throw new \RuntimeException('Rating minimal kontraktor untuk mengikuti tender ini adalah ' . number_format((float) $tender['min_contractor_rating'], 1) . '★.');
                }

                $existing = $db->fetch(
                    'SELECT id, status FROM bids WHERE tender_id = ? AND contractor_profile_id = ? LIMIT 1 FOR UPDATE',
                    [(int) $tender['id'], $cid]
                );
                if ($existing && $existing['status'] !== 'withdrawn') {
                    throw new \RuntimeException('Anda sudah mengajukan penawaran aktif pada tender ini (BR-02).');
                }

                if ($existing) {
                    $db->update('bids', [
                        'offered_price'      => (float) $data['offered_price'],
                        'duration_days'      => (int) $data['duration_days'],
                        'warranty_days'      => (int) $data['warranty_days'],
                        'technical_proposal' => $data['proposal_summary'],
                        'status'             => 'submitted',
                        'submitted_at'       => $now,
                        'withdrawn_at'       => null,
                        'updated_at'         => $now,
                    ], 'id = ?', [(int) $existing['id']]);
                    $id = (int) $existing['id'];
                } else {
                    $id = $db->insert('bids', [
                        'bid_number'            => 'BID/MYT/' . date('Y/m') . '/' . rand_alnum(6),
                        'tender_id'             => (int) $tender['id'],
                        'contractor_profile_id' => $cid,
                        'offered_price'         => (float) $data['offered_price'],
                        'duration_days'         => (int) $data['duration_days'],
                        'warranty_days'         => (int) $data['warranty_days'],
                        'technical_proposal'    => $data['proposal_summary'],
                        'status'                => 'submitted',
                        'submitted_at'          => $now,
                        'created_at'            => $now,
                        'updated_at'            => $now,
                    ]);
                }

                $cnt = (int) $db->fetchValue("SELECT COUNT(*) FROM bids WHERE tender_id = ? AND status NOT IN ('withdrawn', 'draft')", [(int) $tender['id']], 0);
                $db->update('tenders', ['bids_count' => $cnt, 'updated_at' => $now], 'id = ?', [(int) $tender['id']]);

                if ($request->hasFile('rab_file')) {
                    // Nonaktifkan dokumen RAB lama bila mengajukan ulang setelah penarikan
                    $db->query(
                        "UPDATE documents SET deleted_at = ?, updated_at = ?
                         WHERE documentable_type = 'App\\\\Models\\\\Bid' AND documentable_id = ? AND deleted_at IS NULL",
                        [$now, $now, $id]
                    );
                    $storedRab = store_uploaded_file((array) $request->file('rab_file'), "vault/{$tender['proj_code']}/rab", false);
                    $db->insert('documents', [
                        'project_id'        => (int) $tender['proj_id'],
                        'documentable_type' => 'App\\Models\\Bid',
                        'documentable_id'   => $id,
                        'category'          => 'rab',
                        'title'             => 'Dokumen RAB Penawaran — ' . $profile['company_name'],
                        'disk'              => 'local',
                        'path'              => $storedRab['path'],
                        'original_name'     => $storedRab['original_name'],
                        'mime_type'         => $storedRab['mime_type'],
                        'size_bytes'        => $storedRab['size_bytes'],
                        'checksum_sha256'   => $storedRab['checksum'],
                        'version'           => 1,
                        'visibility'        => 'private',
                        'uploaded_by'       => (int) Auth::id(),
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                }

                return $id;
            });
        } catch (\RuntimeException $e) {
            if ($storedRab && !empty($storedRab['abs_path'])) {
                @unlink((string) $storedRab['abs_path']);
            }
            back('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($storedRab && !empty($storedRab['abs_path'])) {
                @unlink((string) $storedRab['abs_path']);
            }
            log_app('warning', 'Gagal menyimpan penawaran tender: ' . $e->getMessage());
            back('error', 'Gagal memproses dokumen atau data penawaran. Silakan coba lagi.');
        }

        if ($tender) {
            (new NotificationService())->notifyUserById(
                (int) $tender['client_id'],
                'bid.submitted',
                'Penawaran Tender Baru Masuk',
                "Terdapat penawaran tertutup (sealed bid) baru pada proyek {$tender['proj_title']}. Penawaran akan terbuka otomatis setelah batas waktu tender berakhir.",
                'App\\Models\\Bid',
                $bidId
            );
        }

        redirect(route('kontraktor.bids.index'), 'success', 'Penawaran berhasil dikirim secara tertutup (sealed bid) kepada Pemilik Proyek!');
    }

    public function withdraw(Request $request, string $bidId): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $db = db();
        $now = now_str();
        try {
            $db->transaction(function () use ($db, $bidId, $profile, $now): void {
                $bid = $db->fetch(
                    'SELECT b.*, t.status AS tender_status, t.bid_deadline FROM bids b JOIN tenders t ON t.id = b.tender_id JOIN projects p ON p.id = t.project_id WHERE b.id = ? AND b.contractor_profile_id = ? AND p.deleted_at IS NULL FOR UPDATE',
                    [(int) $bidId, (int) $profile['id']]
                );
                if (!$bid || (string) $bid['status'] !== 'submitted' || (string) $bid['tender_status'] !== 'published') {
                    throw new \RuntimeException('Penawaran ini tidak dapat ditarik lagi (sudah shortlist/dievaluasi atau tender ditutup).');
                }
                if (!empty($bid['bid_deadline']) && strtotime((string) $bid['bid_deadline']) <= time()) {
                    throw new \RuntimeException('Batas akhir penawaran tender telah berlalu; penawaran tidak dapat ditarik lagi.');
                }

                $db->update('bids', ['status' => 'withdrawn', 'withdrawn_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $bidId]);
                $db->query(
                    "UPDATE documents SET deleted_at = ?, updated_at = ?
                     WHERE documentable_type = 'App\\\\Models\\\\Bid' AND documentable_id = ? AND deleted_at IS NULL",
                    [$now, $now, (int) $bidId]
                );
                $cnt = (int) $db->fetchValue("SELECT COUNT(*) FROM bids WHERE tender_id = ? AND status NOT IN ('withdrawn', 'draft')", [(int) $bid['tender_id']], 0);
                $db->update('tenders', ['bids_count' => $cnt, 'updated_at' => $now], 'id = ?', [(int) $bid['tender_id']]);
            });
        } catch (\RuntimeException $e) {
            back('error', $e->getMessage());
        }

        redirect(route('kontraktor.bids.index'), 'success', 'Penawaran berhasil ditarik.');
    }
}
