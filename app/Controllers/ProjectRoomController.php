<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuditService;
use App\Services\ContractService;
use App\Services\MidtransSnapService;
use App\Services\NotificationService;
use App\Services\PaymentSettlementService;
use Core\Auth;
use Core\Request;
use Core\Response;
use Core\Session;
use Core\Validator;
use RuntimeException;

/**
 * Unified Project Room (6 Tab):
 * 1. Milestone Gate & SPK  2. Log Progres  3. Pembayaran & Escrow
 * 4. Addendum Dua Arah     5. Project Vault 6. Chat, BAST, Ulasan & Sengketa
 */
final class ProjectRoomController
{
    /**
     * Memastikan hanya Klien pemilik proyek, Kontraktor pelaksana, atau Admin yang berwenang (anti-IDOR).
     *
     * @return array{project: array<string,mixed>, contract: ?array<string,mixed>, isClient: bool, isContractor: bool, isAdmin: bool}
     */
    private function authorizeProject(string $code): array
    {
        $db = db();
        $project = $db->fetch(
            'SELECT p.*, u.name AS client_name, u.email AS client_email, u.phone AS client_phone,
                    s.name AS specialization_name, r.name AS regency_name, pr.name AS province_name
             FROM projects p
             JOIN users u ON u.id = p.client_id
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             LEFT JOIN provinces pr ON pr.id = p.province_id
             WHERE p.code = ? AND p.deleted_at IS NULL LIMIT 1',
            [$code]
        );
        if (!$project) {
            abort_http(404, 'Proyek tidak ditemukan.');
        }

        $contract = $db->fetch(
            'SELECT c.*, cp.company_name, cp.business_entity, cp.user_id AS contractor_user_id, cp.nib, cp.npwp, cp.address AS contractor_address, cp.bank_name, cp.bank_account_number, cp.bank_account_holder
             FROM contracts c
             JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             WHERE c.project_id = ? LIMIT 1',
            [(int) $project['id']]
        );

        $user = (array) Auth::user();
        $uid = (int) $user['id'];
        $isAdmin = $user['role'] === 'admin';
        $isClient = $uid === (int) $project['client_id'];
        $isContractor = $contract !== null && $uid === (int) $contract['contractor_user_id'];

        if (!$isAdmin && !$isClient && !$isContractor) {
            abort_http(403, 'Anda tidak memiliki akses ke Ruang Proyek ini.');
        }

        return compact('project', 'contract', 'isClient', 'isContractor', 'isAdmin');
    }

    public function show(Request $request, string $code): string
    {
        $ctx = $this->authorizeProject($code);
        $project = $ctx['project'];
        $contract = $ctx['contract'];
        $db = db();
        $pid = (int) $project['id'];
        $cid = $contract ? (int) $contract['id'] : 0;

        $tab = (string) $request->query('tab', 'milestone');
        if (!in_array($tab, ['milestone', 'progres', 'pembayaran', 'addendum', 'vault', 'komunikasi'], true)) {
            $tab = 'milestone';
        }

        $milestones = $cid ? $db->fetchAll('SELECT * FROM milestones WHERE contract_id = ? ORDER BY sequence ASC', [$cid]) : [];
        $progressReports = $cid ? $db->fetchAll(
            'SELECT pr.*, u.name AS reporter_name, m.name AS milestone_name
             FROM progress_reports pr
             JOIN users u ON u.id = pr.reported_by
             LEFT JOIN milestones m ON m.id = pr.milestone_id
             WHERE pr.contract_id = ? ORDER BY pr.id DESC',
            [$cid]
        ) : [];
        foreach ($progressReports as &$pr) {
            $pr['photos'] = $db->fetchAll(
                "SELECT * FROM documents WHERE documentable_type = 'App\\\\Models\\\\ProgressReport' AND documentable_id = ? AND deleted_at IS NULL",
                [(int) $pr['id']]
            );
        }
        unset($pr);

        $invoices = $cid ? $db->fetchAll(
            'SELECT i.*, m.name AS milestone_name, a.title AS addendum_title
             FROM invoices i
             LEFT JOIN milestones m ON m.id = i.milestone_id
             LEFT JOIN addenda a ON a.id = i.addendum_id
             WHERE i.contract_id = ? ORDER BY i.id ASC',
            [$cid]
        ) : [];
        foreach ($invoices as &$inv) {
            $inv['latest_midtrans'] = $db->fetch(
                "SELECT * FROM payments WHERE invoice_id = ? AND gateway = 'midtrans' AND (snap_token IS NULL OR snap_token NOT LIKE 'sandbox-%') ORDER BY id DESC LIMIT 1",
                [(int) $inv['id']]
            );
        }
        unset($inv);

        $escrowTx = $cid ? $db->fetchAll('SELECT * FROM escrow_transactions WHERE contract_id = ? ORDER BY id DESC LIMIT 40', [$cid]) : [];
        $escrowBalance = $cid ? ContractService::currentEscrowBalance($cid) : 0.0;
        $addenda = $cid ? $db->fetchAll('SELECT a.*, u.name AS proposer_name FROM addenda a JOIN users u ON u.id = a.requested_by WHERE a.contract_id = ? ORDER BY a.id DESC', [$cid]) : [];
        $handovers = $cid ? $db->fetchAll('SELECT * FROM handovers WHERE contract_id = ? ORDER BY id ASC', [$cid]) : [];
        $retention = $cid ? $db->fetch('SELECT * FROM retentions WHERE contract_id = ? LIMIT 1', [$cid]) : null;
        $review = $cid ? $db->fetch('SELECT * FROM reviews WHERE contract_id = ? LIMIT 1', [$cid]) : null;

        if ($ctx['isContractor'] && !$ctx['isAdmin'] && !$ctx['isClient']) {
            $documents = $db->fetchAll(
                "SELECT d.*, u.name AS uploader_name FROM documents d LEFT JOIN users u ON u.id = d.uploaded_by WHERE d.project_id = ? AND d.deleted_at IS NULL AND d.documentable_type != 'App\\\\Models\\\\Bid' AND (d.visibility != 'private' OR d.uploaded_by = ?) ORDER BY d.id DESC",
                [$pid, (int) Auth::id()]
            );
        } else {
            $documents = $db->fetchAll(
                "SELECT d.*, u.name AS uploader_name FROM documents d LEFT JOIN users u ON u.id = d.uploaded_by WHERE d.project_id = ? AND d.deleted_at IS NULL AND d.documentable_type != 'App\\\\Models\\\\Bid' ORDER BY d.id DESC",
                [$pid]
            );
        }
        $messages = array_reverse($db->fetchAll(
            'SELECT pm.*, u.name AS sender_name, u.role AS sender_role FROM project_messages pm JOIN users u ON u.id = pm.sender_id WHERE pm.project_id = ? ORDER BY pm.id DESC LIMIT 100',
            [$pid]
        ));
        $disputes = $cid ? $db->fetchAll('SELECT d.*, u.name AS raiser_name FROM disputes d JOIN users u ON u.id = d.raised_by WHERE d.contract_id = ? ORDER BY d.id DESC', [$cid]) : [];
        foreach ($disputes as &$d) {
            $d['messages'] = $db->fetchAll(
                'SELECT dm.*, u.name AS sender_name, u.role AS sender_role FROM dispute_messages dm JOIN users u ON u.id = dm.user_id WHERE dm.dispute_id = ? AND dm.is_internal_note = 0 ORDER BY dm.id ASC',
                [(int) $d['id']]
            );
        }
        unset($d);

        $clientKey = (string) config('midtrans.client_key', '');
        $hasLiveMidtrans = $clientKey !== '' && $clientKey !== 'SB-Mid-client-xxxxxxxxxxxxxxxx';

        return view('proyek.room', array_merge($ctx, compact(
            'tab', 'milestones', 'progressReports', 'invoices', 'escrowTx', 'escrowBalance',
            'addenda', 'handovers', 'retention', 'review', 'documents', 'messages', 'disputes', 'hasLiveMidtrans'
        )));
    }

    public function signContract(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        $contract = $ctx['contract'];
        if (!$contract) {
            abort_http(404);
        }
        if (!$ctx['isClient'] && !$ctx['isContractor']) {
            abort_http(403, 'Hanya Klien atau Kontraktor yang dapat menandatangani SPK.');
        }

        $now = now_str();
        $db = db();
        try {
            $db->transaction(function () use ($db, $ctx, $contract, $now): void {
                $locked = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $contract['id']]);
                if (!$locked || !in_array((string) $locked['status'], ['pending_signature', 'active'], true)) {
                    throw new RuntimeException('Kontrak tidak dalam status yang dapat ditandatangani.');
                }

                $upd = [];
                if ($ctx['isClient'] && empty($locked['client_signed_at'])) {
                    $upd['client_signed_at'] = $now;
                    $locked['client_signed_at'] = $now;
                }
                if ($ctx['isContractor'] && empty($locked['contractor_signed_at'])) {
                    $upd['contractor_signed_at'] = $now;
                    $locked['contractor_signed_at'] = $now;
                }
                if (empty($upd)) {
                    throw new RuntimeException('Anda sudah menandatangani SPK ini sebelumnya.');
                }

                $upd['updated_at'] = $now;
                if (!empty($locked['client_signed_at']) && !empty($locked['contractor_signed_at']) && (string) $locked['status'] === 'pending_signature') {
                    $upd['status'] = 'active';
                    $upd['activated_at'] = $now;
                    $db->update('projects', ['status' => 'ongoing', 'updated_at' => $now], 'id = ?', [(int) $ctx['project']['id']]);
                }

                $db->update('contracts', $upd, 'id = ?', [(int) $locked['id']]);
                AuditService::record('contract.signed', 'App\\Models\\Contract', (int) $locked['id'], null, $upd, 'Tanda tangan digital SPK dicatat.');
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        redirect(route('projects.room', [$code, 'tab' => 'milestone']), 'success', 'Tanda tangan digital SPK berhasil dicatat!');
    }

    public function storeProgress(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isContractor'] || !$ctx['contract']) {
            abort_http(403, 'Hanya Kontraktor pelaksana yang dapat mengunggah laporan progres.');
        }
        $contract = $ctx['contract'];
        if (!in_array((string) $contract['status'], ['active', 'handover'], true)) {
            back('error', 'Laporan progres hanya dapat diunggah pada kontrak yang berstatus aktif.');
        }

        $v = new Validator($request->all(), [
            'title'                   => 'required|string|min:4|max:150',
            'description'             => 'required|string|min:10|max:3000',
            'report_date'             => 'required|date',
            'cumulative_progress_pct' => 'required|numeric|between:0,100',
            'workers_count'           => 'nullable|integer|min:0|max:5000',
            'weather'                 => 'nullable|in:sunny,cloudy,rainy,storm',
            'milestone_id'            => 'nullable|integer',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $pct = (float) $data['cumulative_progress_pct'];
        if ($pct < (float) $contract['overall_progress']) {
            back('error', 'Persentase progres kumulatif tidak boleh lebih kecil dari progres disetujui terakhir (' . $contract['overall_progress'] . '%).');
        }

        $isClaim = !empty($request->input('is_milestone_claim')) ? 1 : 0;
        $msId = $data['milestone_id'] ? (int) $data['milestone_id'] : null;
        if ($msId) {
            $ms = db()->fetch('SELECT * FROM milestones WHERE id = ? AND contract_id = ? LIMIT 1', [$msId, (int) $contract['id']]);
            if (!$ms) {
                back('error', 'Termin tidak ditemukan pada kontrak ini.');
            }
            if ($isClaim && !in_array((string) $ms['status'], ['funded', 'under_review'], true)) {
                back('error', 'Klaim pencairan hanya dapat diajukan untuk termin yang dananya sudah masuk Escrow (funded).');
            }
            if ($isClaim && (float) $ms['progress_target_percent'] > 0.0 && $pct < (float) $ms['progress_target_percent']) {
                back('error', 'Progres kumulatif (' . $pct . '%) belum mencapai target termin (' . $ms['progress_target_percent'] . '%) untuk mengajukan klaim termin.');
            }
        }

        // Validasi semua foto terlebih dahulu sebelum menyimpan ke DB/disk
        $photos = array_slice($request->multiFiles('photos'), 0, 5);
        foreach ($photos as $photo) {
            $photoErr = Validator::validateFile($photo, ['jpg', 'jpeg', 'png', 'webp'], 5120, false);
            if ($photoErr !== null) {
                Session::flashInput($request->all());
                back('error', 'Foto bukti lapangan tidak valid: ' . $photoErr);
            }
        }

        $now = now_str();
        $uid = (int) Auth::id();
        $storedPhotos = [];
        $savedAbsPaths = [];
        try {
            foreach ($photos as $photo) {
                $stored = store_uploaded_file($photo, "vault/{$code}/progres", false);
                $storedPhotos[] = $stored;
                $savedAbsPaths[] = $stored['abs_path'];
            }

            $photoTitle = mb_substr('Foto Progres — ' . $data['title'], 0, 191);
            $reportId = db()->transaction(function () use ($contract, $msId, $uid, $data, $pct, $request, $isClaim, $now, $ctx, $storedPhotos, $photoTitle): int {
                $rid = db()->insert('progress_reports', [
                    'contract_id'        => (int) $contract['id'],
                    'milestone_id'       => $msId,
                    'reported_by'        => $uid,
                    'report_date'        => date('Y-m-d', strtotime((string) $data['report_date'])),
                    'title'              => $data['title'],
                    'description'        => $data['description'],
                    'progress_percent'   => $pct,
                    'previous_percent'   => (float) $contract['overall_progress'],
                    'workers_count'      => $data['workers_count'] !== null && $data['workers_count'] !== '' ? (int) $data['workers_count'] : null,
                    'weather'            => $data['weather'] ?: null,
                    'issues'             => mb_substr($request->string('issues', ''), 0, 2000) ?: null,
                    'is_milestone_claim' => $isClaim,
                    'status'             => 'submitted',
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);

                if ($msId && $isClaim) {
                    db()->query("UPDATE milestones SET status = 'under_review', submitted_at = ?, updated_at = ? WHERE id = ? AND status = 'funded'", [$now, $now, $msId]);
                }

                foreach ($storedPhotos as $stored) {
                    db()->insert('documents', [
                        'project_id'        => (int) $ctx['project']['id'],
                        'documentable_type' => 'App\\Models\\ProgressReport',
                        'documentable_id'   => $rid,
                        'category'          => 'progress_photo',
                        'title'             => $photoTitle,
                        'disk'              => 'local',
                        'path'              => $stored['path'],
                        'original_name'     => $stored['original_name'],
                        'mime_type'         => $stored['mime_type'],
                        'size_bytes'        => $stored['size_bytes'],
                        'checksum_sha256'   => $stored['checksum'],
                        'version'           => 1,
                        'visibility'        => 'project_members',
                        'uploaded_by'       => $uid,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                }

                return $rid;
            });
        } catch (\Throwable $e) {
            foreach ($savedAbsPaths as $ap) {
                @unlink($ap);
            }
            log_app('warning', 'Gagal menyimpan laporan progres: ' . $e->getMessage());
            Session::flashInput($request->all());
            back('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal menyimpan laporan progres. Silakan coba lagi.');
        }

        (new NotificationService())->notifyUserById(
            (int) $ctx['project']['client_id'],
            'progress.submitted',
            'Laporan Progres Lapangan Baru',
            "Kontraktor mengunggah laporan progres {$pct}% ({$data['title']}) pada proyek {$ctx['project']['title']}.",
            'App\\Models\\ProgressReport',
            $reportId
        );

        redirect(route('projects.room', [$code, 'tab' => 'progres']), 'success', 'Laporan progres lapangan berhasil dikirim untuk ditinjau Klien.');
    }

    public function reviewProgress(Request $request, string $code, string $reportId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isClient'] || !$ctx['contract']) {
            abort_http(403, 'Hanya Klien pemilik proyek yang dapat meninjau laporan progres.');
        }

        $decision = $request->string('decision', '');
        if (!in_array($decision, ['approved', 'revision_requested'], true)) {
            back('error', 'Keputusan review tidak valid.');
        }
        $notes = $request->string('review_notes', '');
        if (mb_strlen($notes) > 2000) {
            back('error', 'Catatan review maksimal 2.000 karakter.');
        }
        if ($decision === 'revision_requested' && $notes === '') {
            back('error', 'Catatan revisi wajib diisi jika meminta perbaikan.');
        }

        $db = db();
        $now = now_str();
        $autoApprovedMs = null;

        try {
            $db->transaction(function () use ($db, $ctx, $reportId, $decision, $notes, $now, &$autoApprovedMs): void {
                $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $ctx['contract']['id']]);
                if (!$contract || !in_array((string) $contract['status'], ['active', 'handover'], true)) {
                    throw new RuntimeException('Laporan progres hanya dapat ditinjau pada kontrak berstatus aktif.');
                }
                $report = $db->fetch('SELECT * FROM progress_reports WHERE id = ? AND contract_id = ? FOR UPDATE', [(int) $reportId, (int) $contract['id']]);
                if (!$report) {
                    throw new RuntimeException('Laporan progres tidak ditemukan.');
                }
                if ((string) $report['status'] !== 'submitted') {
                    throw new RuntimeException('Laporan progres ini sudah ditinjau sebelumnya.');
                }

                $db->update('progress_reports', [
                    'status'       => $decision,
                    'reviewed_by'  => (int) Auth::id(),
                    'reviewed_at'  => $now,
                    'review_notes' => $notes ?: null,
                    'updated_at'   => $now,
                ], 'id = ?', [(int) $reportId]);

                if ($decision === 'approved') {
                    $newPct = max((float) $contract['overall_progress'], (float) $report['progress_percent']);
                    $db->update('contracts', ['overall_progress' => $newPct, 'updated_at' => $now], 'id = ?', [(int) $contract['id']]);

                    // Hanya otomatis setujui termin bila laporan memang diajukan sebagai klaim termin (is_milestone_claim = 1)
                    if (!empty($report['milestone_id']) && (int) ($report['is_milestone_claim'] ?? 0) === 1) {
                        $ms = $db->fetch('SELECT * FROM milestones WHERE id = ? AND contract_id = ? FOR UPDATE', [(int) $report['milestone_id'], (int) $contract['id']]);
                        if ($ms && in_array((string) $ms['status'], ['funded', 'under_review'], true) && $newPct >= (float) $ms['progress_target_percent']) {
                            $db->update('milestones', [
                                'status'      => 'approved',
                                'approved_by' => (int) Auth::id(),
                                'approved_at' => $now,
                                'updated_at'  => $now,
                            ], 'id = ?', [(int) $ms['id']]);
                            AuditService::record('milestone.approved', 'App\\Models\\Milestone', (int) $ms['id'], ['status' => $ms['status']], ['status' => 'approved'], "Termin {$ms['name']} disetujui otomatis melalui persetujuan progres.");
                            $autoApprovedMs = $ms;
                        }
                    }
                } elseif (!empty($report['milestone_id']) && (int) ($report['is_milestone_claim'] ?? 0) === 1) {
                    $db->query(
                        "UPDATE milestones SET status = 'funded', revision_count = revision_count + 1, updated_at = ? WHERE id = ? AND contract_id = ? AND status = 'under_review'",
                        [$now, (int) $report['milestone_id'], (int) $contract['id']]
                    );
                }
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        if ($autoApprovedMs !== null) {
            (new NotificationService())->notifyAdmins(
                'milestone.approved',
                'Termin Siap Dicairkan',
                "{$autoApprovedMs['name']} pada {$ctx['contract']['contract_number']} telah disetujui klien melalui progres lapangan dan siap dicairkan.",
                'App\\Models\\Milestone',
                (int) $autoApprovedMs['id']
            );
        }

        redirect(route('projects.room', [$code, 'tab' => 'progres']), 'success', $decision === 'approved' ? 'Laporan progres disetujui!' : 'Permintaan revisi progres telah dikirim ke kontraktor.');
    }

    public function approveMilestone(Request $request, string $code, string $milestoneId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isClient'] || !$ctx['contract']) {
            abort_http(403, 'Hanya Klien yang dapat menyetujui pencairan termin.');
        }
        if (!in_array((string) $ctx['contract']['status'], ['active', 'handover', 'retention'], true)) {
            back('error', 'Persetujuan termin hanya tersedia pada kontrak yang berstatus aktif.');
        }

        $db = db();
        $now = now_str();
        $approvedMs = null;

        try {
            $db->transaction(function () use ($db, $ctx, $milestoneId, $now, &$approvedMs): void {
                $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $ctx['contract']['id']]);
                if (!$contract || !in_array((string) $contract['status'], ['active', 'handover', 'retention'], true)) {
                    throw new RuntimeException('Persetujuan termin hanya tersedia pada kontrak yang berstatus aktif.');
                }
                $ms = $db->fetch('SELECT * FROM milestones WHERE id = ? AND contract_id = ? FOR UPDATE', [(int) $milestoneId, (int) $contract['id']]);
                if (!$ms || !in_array((string) $ms['status'], ['funded', 'under_review'], true)) {
                    throw new RuntimeException('Termin belum didanai di Escrow atau sudah disetujui sebelumnya.');
                }
                $targetPct = (float) $ms['progress_target_percent'];
                if ($targetPct > 0.0 && (float) $contract['overall_progress'] < $targetPct) {
                    throw new RuntimeException("Progres fisik terverifikasi ({$contract['overall_progress']}%) belum mencapai target termin ini ({$targetPct}%). Setujui laporan progres terlebih dahulu.");
                }

                $affected = $db->query(
                    "UPDATE milestones SET status = 'approved', approved_by = ?, approved_at = ?, updated_at = ? WHERE id = ? AND contract_id = ? AND status IN ('funded', 'under_review')",
                    [(int) Auth::id(), $now, $now, (int) $milestoneId, (int) $contract['id']]
                )->rowCount();
                if ($affected !== 1) {
                    throw new RuntimeException('Termin sudah diproses oleh permintaan lain.');
                }

                AuditService::record('milestone.approved', 'App\\Models\\Milestone', (int) $milestoneId, ['status' => $ms['status']], ['status' => 'approved'], "Klien menyetujui {$ms['name']} untuk pencairan Escrow.");
                $approvedMs = $ms;
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        (new NotificationService())->notifyAdmins('milestone.approved', 'Termin Siap Dicairkan', "{$approvedMs['name']} pada {$ctx['contract']['contract_number']} telah disetujui klien dan siap dicairkan.", 'App\\Models\\Milestone', (int) $milestoneId);

        redirect(route('projects.room', [$code, 'tab' => 'milestone']), 'success', "{$approvedMs['name']} disetujui dan masuk antrean pencairan Admin Escrow.");
    }

    public function payInvoice(Request $request, string $code, string $invoiceId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isClient'] || !$ctx['contract']) {
            abort_http(403, 'Hanya Klien yang dapat membayar invoice.');
        }
        $allowSim = config('app.env') === 'local'
            && !(bool) config('midtrans.is_production', false)
            && (bool) config('midtrans.allow_simulation', false);
        if (!$allowSim) {
            abort_http(403, 'Pembayaran simulasi tidak diaktifkan.');
        }
        if ((string) $ctx['contract']['status'] === 'pending_signature') {
            back('error', 'Kontrak SPK harus ditandatangani oleh Klien dan Kontraktor terlebih dahulu sebelum pembayaran ke Escrow dibuka.');
        }
        if (!in_array((string) $ctx['contract']['status'], ['active', 'handover', 'retention'], true)) {
            back('error', 'Kontrak tidak dalam status yang dapat menerima pembayaran.');
        }

        $inv = db()->fetch('SELECT * FROM invoices WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $invoiceId, (int) $ctx['contract']['id']]);
        if (!$inv) {
            abort_http(404);
        }

        try {
            (new PaymentSettlementService())->settleInvoice(
                invoiceId: (int) $inv['id'],
                existingPaymentId: null,
                paymentData: [
                    'snap_token'         => 'sandbox-' . bin2hex(random_bytes(10)),
                    'payment_type'       => 'bank_transfer',
                    'bank'               => 'bca',
                    'va_number'          => '8077' . random_int(10000000, 99999999),
                    'transaction_id'     => uuid_v4(),
                    'transaction_status' => 'settlement',
                    'fraud_status'       => 'accept',
                ],
                actorUserId: (int) Auth::id(),
                sourceLabel: 'Midtrans Sandbox'
            );
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        $target = $request->input('redirect_to') === 'payments'
            ? route('klien.payments.index')
            : route('projects.room', [$code, 'tab' => 'pembayaran']);
        redirect($target, 'success', 'Pembayaran termin berhasil! Dana kini ditahan aman di rekening Escrow MyTender.');
    }

    public function createSnapToken(Request $request, string $code, string $invoiceId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isClient'] || !$ctx['contract']) {
            json_response(['success' => false, 'message' => 'Hanya Klien pemilik proyek yang dapat membayar tagihan.'], 403);
        }
        if ((string) $ctx['contract']['status'] === 'pending_signature') {
            json_response(['success' => false, 'message' => 'Kontrak SPK harus ditandatangani oleh kedua pihak terlebih dahulu sebelum pembayaran dibuka.'], 422);
        }
        if (!in_array((string) $ctx['contract']['status'], ['active', 'handover', 'retention'], true)) {
            json_response(['success' => false, 'message' => 'Kontrak tidak dalam status yang dapat menerima pembayaran.'], 422);
        }
        $inv = db()->fetch('SELECT id FROM invoices WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $invoiceId, (int) $ctx['contract']['id']]);
        if (!$inv) {
            json_response(['success' => false, 'message' => 'Invoice tidak ditemukan.'], 404);
        }

        try {
            $data = (new MidtransSnapService())->createTransaction((int) $invoiceId, (array) Auth::user());
            json_response(['success' => true, 'data' => $data]);
        } catch (RuntimeException $e) {
            json_response(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncMidtransInvoice(Request $request, string $code, string $invoiceId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['contract']) {
            abort_http(404);
        }
        $inv = db()->fetch('SELECT id FROM invoices WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $invoiceId, (int) $ctx['contract']['id']]);
        if (!$inv) {
            abort_http(404);
        }

        $orderId = trim((string) $request->input('order_id', '')) ?: null;
        try {
            $res = (new MidtransSnapService())->syncStatus((int) $invoiceId, $orderId, (int) Auth::id());
            if ($request->expectsJson()) {
                json_response(['success' => true, 'data' => $res]);
            }
            back($res['settled'] ? 'success' : 'info', $res['message']);
        } catch (RuntimeException $e) {
            if ($request->expectsJson()) {
                json_response(['success' => false, 'message' => $e->getMessage()], 422);
            }
            back('error', $e->getMessage());
        }
    }

    public function storeAddendum(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        if ((!$ctx['isClient'] && !$ctx['isContractor']) || !$ctx['contract']) {
            abort_http(403);
        }
        if ((string) $ctx['contract']['status'] !== 'active') {
            back('error', 'Addendum hanya dapat diajukan saat kontrak berstatus aktif.');
        }
        $hasSettledHandover = db()->fetch(
            "SELECT id FROM milestones WHERE contract_id = ? AND type = 'handover' AND status IN ('approved', 'disbursed') LIMIT 1",
            [(int) $ctx['contract']['id']]
        );
        $hasRetentionRow = db()->fetch('SELECT id FROM retentions WHERE contract_id = ? LIMIT 1', [(int) $ctx['contract']['id']]);
        if ($hasSettledHandover || $hasRetentionRow) {
            back('error', 'Addendum tidak dapat diajukan lagi karena termin serah terima sudah disetujui/dicairkan atau dana retensi telah terbentuk.');
        }
        $v = new Validator($request->all(), [
            'title'                => 'required|string|min:4|max:150',
            'value_change'         => 'required|numeric|between:-999999999999,999999999999',
            'duration_change_days' => 'required|integer|between:-365,365',
            'reason'               => 'required|string|min:5|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $delta = (float) $data['value_change'];
        $durDelta = (int) $data['duration_change_days'];
        if ($delta == 0.0 && $durDelta === 0) {
            back('error', 'Perubahan nilai atau durasi kontrak harus diisi (tidak boleh keduanya 0).');
        }
        $curVal = (float) $ctx['contract']['current_value'];
        if (($curVal + $delta) <= 0) {
            back('error', 'Nilai kontrak setelah addendum harus lebih dari Rp 0.');
        }

        $type = match (true) {
            $delta != 0.0 && $durDelta !== 0 => 'mixed',
            $delta > 0.0                     => 'additional_work',
            $delta < 0.0                     => 'reduced_work',
            default                          => 'time_extension',
        };

        $now = now_str();
        $curDur = (int) $ctx['contract']['current_duration_days'];
        $addNumber = 'ADD/MYT/' . date('Y/m') . '/' . rand_alnum(6);
        $addId = db()->insert('addenda', [
            'addendum_number'      => $addNumber,
            'contract_id'          => (int) $ctx['contract']['id'],
            'requested_by'         => (int) Auth::id(),
            'requester_role'       => $ctx['isClient'] ? 'client' : 'contractor',
            'type'                 => $type,
            'title'                => $data['title'],
            'reason'               => $data['reason'],
            'value_before'         => $curVal,
            'value_change'         => $delta,
            'value_after'          => round($curVal + $delta, 2),
            'duration_before'      => $curDur,
            'duration_change_days' => $durDelta,
            'duration_after'       => max(1, min(3650, $curDur + $durDelta)),
            'status'               => 'pending_approval',
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        $counterpartyId = $ctx['isClient'] ? (int) $ctx['contract']['contractor_user_id'] : (int) $ctx['project']['client_id'];
        (new NotificationService())->notifyUserById(
            $counterpartyId,
            'addendum.proposed',
            "Pengajuan Addendum Baru ({$addNumber})",
            "Terdapat pengajuan addendum \"{$data['title']}\" pada proyek {$ctx['project']['title']} menunggu persetujuan Anda.",
            'App\\Models\\Addendum',
            $addId
        );

        redirect(route('projects.room', [$code, 'tab' => 'addendum']), 'success', 'Pengajuan Addendum berhasil dikirim untuk ditinjau pihak lawan.');
    }

    public function respondAddendum(Request $request, string $code, string $addendumId): never
    {
        $ctx = $this->authorizeProject($code);
        if ((!$ctx['isClient'] && !$ctx['isContractor']) || !$ctx['contract']) {
            abort_http(403);
        }

        $contractId = (int) $ctx['contract']['id'];
        $add = db()->fetch('SELECT * FROM addenda WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $addendumId, $contractId]);
        if (!$add) {
            abort_http(404, 'Addendum tidak ditemukan pada kontrak ini.');
        }

        $decision = $request->string('decision', '');
        $notesRaw = $request->string('response_notes', '');
        if (mb_strlen($notesRaw) > 2000) {
            back('error', 'Catatan tanggapan addendum maksimal 2.000 karakter.');
        }
        $notes = $notesRaw !== '' ? $notesRaw : null;

        if ($decision === 'approved') {
            try {
                (new ContractService())->approveAddendum((int) $addendumId, (int) Auth::id(), $notes, $contractId);
                redirect(route('projects.room', [$code, 'tab' => 'addendum']), 'success', 'Addendum disetujui! Nilai dan durasi kontrak telah diperbarui.');
            } catch (RuntimeException $e) {
                back('error', $e->getMessage());
            }
        } elseif ($decision === 'rejected') {
            $now = now_str();
            $db = db();
            try {
                $db->transaction(function () use ($db, $addendumId, $contractId, $notes, $now): void {
                    $lockedContract = $db->fetch('SELECT id, status FROM contracts WHERE id = ? FOR UPDATE', [$contractId]);
                    if (!$lockedContract || (string) $lockedContract['status'] !== 'active') {
                        throw new RuntimeException('Addendum hanya dapat ditolak pada kontrak yang berstatus aktif.');
                    }
                    $lockedAdd = $db->fetch('SELECT * FROM addenda WHERE id = ? AND contract_id = ? FOR UPDATE', [(int) $addendumId, $contractId]);
                    if (!$lockedAdd || (string) $lockedAdd['status'] !== 'pending_approval' || (int) $lockedAdd['requested_by'] === (int) Auth::id()) {
                        throw new RuntimeException('Addendum tidak dapat ditolak atau sudah diproses.');
                    }
                    $affected = $db->query(
                        "UPDATE addenda SET status = 'rejected', responded_by = ?, responded_at = ?, response_notes = ?, updated_at = ?
                         WHERE id = ? AND contract_id = ? AND status = 'pending_approval'",
                        [(int) Auth::id(), $now, $notes, $now, (int) $addendumId, $contractId]
                    )->rowCount();
                    if ($affected !== 1) {
                        throw new RuntimeException('Addendum sudah diproses oleh permintaan lain.');
                    }
                });
            } catch (RuntimeException $e) {
                back('error', $e->getMessage());
            }
            (new NotificationService())->notifyUserById(
                (int) $add['requested_by'],
                'addendum.rejected',
                "Addendum {$add['addendum_number']} Ditolak",
                "Pengajuan addendum \"{$add['title']}\" pada proyek {$ctx['project']['title']} ditolak oleh pihak lawan.",
                'App\\Models\\Addendum',
                (int) $addendumId
            );
            redirect(route('projects.room', [$code, 'tab' => 'addendum']), 'success', 'Pengajuan Addendum ditolak.');
        }

        back('error', 'Keputusan tidak valid.');
    }

    public function issueHandover(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        if ((!$ctx['isClient'] && !$ctx['isContractor']) || !$ctx['contract']) {
            abort_http(403);
        }
        $contract = $ctx['contract'];
        $type = (string) $request->input('type', 'pho');
        if (!in_array($type, ['pho', 'fho'], true)) {
            back('error', 'Tipe BAST tidak valid.');
        }

        $db = db();
        $now = now_str();
        $inspNote = $request->string('inspection_notes', '');
        $defNote = $request->string('defect_notes', '');
        if (mb_strlen($inspNote) > 2000 || mb_strlen($defNote) > 2000) {
            back('error', 'Catatan pemeriksaan/cacat mutu maksimal 2.000 karakter.');
        }
        $combinedNotes = trim($inspNote . ($defNote !== '' ? "\nCatatan Cacat Mutu: " . $defNote : ''));
        $notifyCounterpartyId = null;
        $notifyAdminsFho = false;
        $successMsg = '';

        try {
            $db->transaction(function () use ($db, $ctx, $contract, $type, $now, $combinedNotes, &$notifyCounterpartyId, &$notifyAdminsFho, &$successMsg): void {
                $lockedContract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $contract['id']]);
                $allowedStatuses = $type === 'pho' ? ['active', 'handover'] : ['retention', 'handover'];
                if (!$lockedContract || !in_array((string) $lockedContract['status'], $allowedStatuses, true)) {
                    throw new RuntimeException('Kontrak tidak dalam status yang dapat menerbitkan ' . strtoupper($type) . ' (status saat ini: ' . ($lockedContract['status'] ?? '-') . ').');
                }

                $openDisputeCheck = (int) $db->fetchValue("SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND status NOT IN ('resolved','closed')", [(int) $lockedContract['id']], 0);
                if ($openDisputeCheck > 0) {
                    throw new RuntimeException('BAST tidak dapat diproses selama masih ada tiket sengketa aktif pada kontrak ini.');
                }

                if ((float) $lockedContract['overall_progress'] < 100.0) {
                    throw new RuntimeException('BAST hanya dapat diproses setelah progres fisik mencapai 100%.');
                }

                if ($type === 'fho') {
                    $signedPho = $db->fetch("SELECT id FROM handovers WHERE contract_id = ? AND type = 'pho' AND status = 'signed' LIMIT 1", [(int) $lockedContract['id']]);
                    if (!$signedPho) {
                        throw new RuntimeException('BAST II (FHO) baru dapat diproses setelah BAST I (PHO) ditandatangani kedua pihak.');
                    }
                    $undisbursedMs = (int) $db->fetchValue("SELECT COUNT(*) FROM milestones WHERE contract_id = ? AND status NOT IN ('disbursed','cancelled')", [(int) $lockedContract['id']], 0);
                    if ($undisbursedMs > 0) {
                        throw new RuntimeException('BAST II (FHO) baru dapat diterbitkan setelah seluruh termin pekerjaan (termasuk termin serah terima) selesai dicairkan.');
                    }
                    if ((float) $lockedContract['retention_percent'] > 0) {
                        $hasRet = $db->fetch('SELECT id FROM retentions WHERE contract_id = ? LIMIT 1', [(int) $lockedContract['id']]);
                        if (!$hasRet) {
                            throw new RuntimeException('Data retensi belum terbentuk. Pastikan pencairan termin serah terima sudah selesai diproses Admin.');
                        }
                    }
                    $openDispute = (int) $db->fetchValue("SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND status NOT IN ('resolved','closed')", [(int) $lockedContract['id']], 0);
                    if ($openDispute > 0) {
                        throw new RuntimeException('BAST II (FHO) tidak dapat diproses selama masih ada sengketa aktif.');
                    }
                }

                $existing = $db->fetch('SELECT * FROM handovers WHERE contract_id = ? AND type = ? FOR UPDATE', [(int) $lockedContract['id'], $type]);
                if ($existing) {
                    if ((string) $existing['status'] === 'signed') {
                        throw new RuntimeException('Berita acara ' . strtoupper($type) . ' sudah ditandatangani kedua pihak.');
                    }
                    if ($ctx['isClient'] && !empty($existing['client_signed_at'])) {
                        throw new RuntimeException('Anda sudah menandatangani ' . strtoupper($type) . '. Menunggu tanda tangan Kontraktor.');
                    }
                    if ($ctx['isContractor'] && !empty($existing['contractor_signed_at'])) {
                        throw new RuntimeException('Anda sudah menandatangani ' . strtoupper($type) . '. Menunggu tanda tangan Klien.');
                    }

                    // Pihak lawan mengonfirmasi & menandatangani BAST
                    $upd = [
                        'status'     => 'signed',
                        'signed_at'  => $now,
                        'updated_at' => $now,
                    ];
                    if ($ctx['isClient']) {
                        $upd['client_signed_at'] = $now;
                    } else {
                        $upd['contractor_signed_at'] = $now;
                    }
                    if ($combinedNotes !== '') {
                        $upd['defect_notes'] = trim((string) $existing['defect_notes'] . "\nCatatan Pihak Lawan: " . $combinedNotes);
                    }
                    $db->update('handovers', $upd, 'id = ?', [(int) $existing['id']]);

                    if ($type === 'pho') {
                        $nextContractStatus = (float) ($lockedContract['retention_percent'] ?? 0) > 0.0 ? 'retention' : 'handover';
                        $db->update('contracts', ['status' => $nextContractStatus, 'updated_at' => $now], 'id = ?', [(int) $lockedContract['id']]);
                        $db->update('projects', ['status' => $nextContractStatus, 'updated_at' => $now], 'id = ?', [(int) $ctx['project']['id']]);
                        $db->query('UPDATE retentions SET handover_id = ?, updated_at = ? WHERE contract_id = ? AND handover_id IS NULL', [(int) $existing['id'], $now, (int) $lockedContract['id']]);
                    } else {
                        $notifyAdminsFho = true;
                    }

                    AuditService::record('handover.signed', 'App\\Models\\Handover', (int) $existing['id'], ['status' => $existing['status']], ['status' => 'signed', 'type' => $type], "BAST {$existing['bast_number']} ditandatangani kedua pihak.");
                    $successMsg = 'Berita Acara ' . strtoupper($type) . ' resmi ditandatangani kedua pihak!';
                    return;
                }

                // Pengajuan awal BAST oleh satu pihak (status = pending_signature, menunggu TTD pihak lawan)
                $bastNo = 'BAST-' . ($type === 'pho' ? 'I' : 'II') . '/' . date('Y/m') . '/' . rand_alnum(6);
                $hid = $db->insert('handovers', [
                    'bast_number'          => $bastNo,
                    'contract_id'          => (int) $lockedContract['id'],
                    'type'                 => $type,
                    'inspection_date'      => today_str(),
                    'defect_notes'         => $combinedNotes ?: 'Pemeriksaan lapangan selesai sesuai spesifikasi kontrak.',
                    'client_signed_at'     => $ctx['isClient'] ? $now : null,
                    'contractor_signed_at' => $ctx['isContractor'] ? $now : null,
                    'signed_at'            => null,
                    'status'               => 'pending_signature',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);

                AuditService::record('handover.proposed', 'App\\Models\\Handover', $hid, null, ['status' => 'pending_signature', 'type' => $type], "Pengajuan BAST {$bastNo} menunggu tanda tangan pihak lawan.");
                $notifyCounterpartyId = $ctx['isClient'] ? (int) $contract['contractor_user_id'] : (int) $contract['client_id'];
                $successMsg = 'Pengajuan ' . strtoupper($type) . ' (' . $bastNo . ') berhasil dibuat dan menunggu tanda tangan pihak lawan.';
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        if ($notifyCounterpartyId !== null) {
            (new NotificationService())->notifyUserById(
                $notifyCounterpartyId,
                'handover.pending_signature',
                'Menunggu Tanda Tangan ' . strtoupper($type),
                "Pihak lawan telah menandatangani berita acara " . strtoupper($type) . " pada proyek {$ctx['project']['title']}. Silakan tinjau dan konfirmasi di Ruang Proyek.",
                'App\\Models\\Contract',
                (int) $contract['id']
            );
        }
        if ($notifyAdminsFho) {
            (new NotificationService())->notifyAdmins(
                'handover.fho_signed',
                'BAST II (FHO) Ditandatangani — Retensi Siap Dilepas',
                "BAST II (FHO) pada kontrak {$contract['contract_number']} telah ditandatangani kedua pihak.",
                'App\\Models\\Contract',
                (int) $contract['id']
            );
        }

        redirect(route('projects.room', [$code, 'tab' => 'komunikasi']), 'success', $successMsg);
    }

    public function storeReview(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['isClient'] || !$ctx['contract']) {
            abort_http(403, 'Hanya Klien yang dapat memberikan ulasan.');
        }
        $contract = $ctx['contract'];
        if (!in_array((string) $contract['status'], ['retention', 'completed'], true)) {
            back('error', 'Ulasan baru dapat diberikan setelah proyek memasuki tahap serah terima / selesai.');
        }
        if (db()->fetch('SELECT id FROM reviews WHERE contract_id = ? LIMIT 1', [(int) $contract['id']])) {
            back('error', 'Ulasan untuk kontrak ini sudah pernah diberikan (BR-10).');
        }

        $v = new Validator($request->all(), [
            'rating_overall'       => 'required|integer|between:1,5',
            'rating_quality'       => 'required|integer|between:1,5',
            'rating_timeliness'    => 'required|integer|between:1,5',
            'rating_communication' => 'required|integer|between:1,5',
            'comment'              => 'required|string|min:5|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $d = $v->validated();
        $now = now_str();
        $cid = (int) $contract['contractor_profile_id'];
        $db = db();
        try {
            $db->transaction(function () use ($db, $contract, $cid, $d, $now): void {
                $lockedContract = $db->fetch('SELECT id, status FROM contracts WHERE id = ? FOR UPDATE', [(int) $contract['id']]);
                if (!$lockedContract || !in_array((string) $lockedContract['status'], ['retention', 'completed'], true)) {
                    throw new RuntimeException('Ulasan baru dapat diberikan setelah proyek memasuki tahap serah terima / selesai.');
                }
                if ($db->fetch('SELECT id FROM reviews WHERE contract_id = ? LIMIT 1 FOR UPDATE', [(int) $contract['id']])) {
                    throw new RuntimeException('Ulasan untuk kontrak ini sudah pernah diberikan (BR-10).');
                }
                $db->insert('reviews', [
                    'contract_id'           => (int) $contract['id'],
                    'client_id'             => (int) Auth::id(),
                    'contractor_profile_id' => $cid,
                    'rating'                => (int) $d['rating_overall'],
                    'quality_rating'        => (int) $d['rating_quality'],
                    'timeliness_rating'     => (int) $d['rating_timeliness'],
                    'communication_rating'  => (int) $d['rating_communication'],
                    'comment'               => $d['comment'],
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);

                // ALG-15: Agregasi ulang rating eksak kontraktor secara atomik
                $agg = $db->fetch('SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE contractor_profile_id = ?', [$cid]);
                $db->update('contractor_profiles', [
                    'rating_avg'   => round((float) ($agg['avg_r'] ?? 0), 2),
                    'rating_count' => (int) ($agg['cnt'] ?? 0),
                    'updated_at'   => $now,
                ], 'id = ?', [$cid]);
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                back('error', 'Ulasan untuk kontrak ini sudah pernah diberikan (BR-10).');
            }
            throw $e;
        }

        redirect(route('projects.room', [$code, 'tab' => 'komunikasi']), 'success', 'Terima kasih! Ulasan dan rating kontraktor berhasil disimpan.');
    }

    public function uploadDocument(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        $v = new Validator($request->all(), [
            'title'    => 'required|string|min:3|max:191',
            'category' => 'required|in:floor_plan,site_photo,reference,rab,quotation,spk,invoice,receipt,progress_photo,addendum,bast,dispute_evidence,other',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }
        $fileErr = Validator::validateFile($request->file('file'), ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'doc', 'docx'], 10240, true);
        if ($fileErr !== null) {
            back('error', $fileErr);
        }

        $d = $v->validated();
        $stored = null;
        try {
            $stored = store_uploaded_file((array) $request->file('file'), "vault/{$code}", false);
            $pid = (int) $ctx['project']['id'];
            $maxVer = (int) db()->fetchValue('SELECT COALESCE(MAX(version), 0) FROM documents WHERE project_id = ? AND category = ?', [$pid, $d['category']], 0);
            $now = now_str();

            db()->insert('documents', [
                'project_id'        => $pid,
                'documentable_type' => 'App\\Models\\Project',
                'documentable_id'   => $pid,
                'category'          => $d['category'],
                'title'             => $d['title'],
                'disk'              => 'local',
                'path'              => $stored['path'],
                'original_name'     => $stored['original_name'],
                'mime_type'         => $stored['mime_type'],
                'size_bytes'        => $stored['size_bytes'],
                'checksum_sha256'   => $stored['checksum'],
                'version'           => $maxVer + 1,
                'visibility'        => 'project_members',
                'uploaded_by'       => (int) Auth::id(),
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
        } catch (\Throwable $e) {
            if (is_array($stored) && !empty($stored['abs_path'])) {
                @unlink((string) $stored['abs_path']);
            }
            log_app('warning', 'Gagal unggah dokumen vault: ' . $e->getMessage());
            back('error', $e instanceof RuntimeException ? $e->getMessage() : 'Gagal mengunggah dokumen ke Project Vault.');
        }

        redirect(route('projects.room', [$code, 'tab' => 'vault']), 'success', 'Dokumen berhasil diunggah ke Project Vault (SHA-256 terverifikasi).');
    }

    public function downloadDocument(Request $request, string $code, string $docId): never
    {
        $ctx = $this->authorizeProject($code);
        $doc = db()->fetch(
            "SELECT * FROM documents WHERE id = ? AND project_id = ? AND deleted_at IS NULL AND documentable_type != 'App\\\\Models\\\\Bid' LIMIT 1",
            [(int) $docId, (int) $ctx['project']['id']]
        );
        if (!$doc) {
            abort_http(404);
        }
        if (
            $ctx['isContractor']
            && !$ctx['isAdmin']
            && !$ctx['isClient']
            && (string) ($doc['visibility'] ?? '') === 'private'
            && (int) $doc['uploaded_by'] !== (int) Auth::id()
        ) {
            abort_http(403, 'Anda tidak memiliki izin mengunduh dokumen privat ini.');
        }
        Response::download(private_file_path((string) $doc['path']), (string) ($doc['original_name'] ?: basename((string) $doc['path'])));
    }

    public function storeMessage(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        $body = $request->string('body', '');
        if ($body === '') {
            back('error', 'Pesan tidak boleh kosong.');
        }
        if (mb_strlen($body) > 3000) {
            back('error', 'Panjang pesan maksimal 3.000 karakter.');
        }
        $now = now_str();
        db()->insert('project_messages', [
            'project_id' => (int) $ctx['project']['id'],
            'sender_id'  => (int) Auth::id(),
            'body'       => $body,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        redirect(route('projects.room', [$code, 'tab' => 'komunikasi']), 'success', 'Pesan terkirim.');
    }

    public function storeDispute(Request $request, string $code): never
    {
        $ctx = $this->authorizeProject($code);
        if ((!$ctx['isClient'] && !$ctx['isContractor']) || !$ctx['contract']) {
            abort_http(403, 'Hanya Klien atau Kontraktor pelaksana yang dapat membuka sengketa.');
        }
        $contractStatus = (string) $ctx['contract']['status'];
        $allowPendingPaymentValve = $contractStatus === 'pending_signature'
            && $request->string('category', '') === 'payment'
            && ContractService::currentEscrowBalance((int) $ctx['contract']['id']) > 0;
        if (in_array($contractStatus, ['completed', 'terminated'], true) || ($contractStatus === 'pending_signature' && !$allowPendingPaymentValve)) {
            back('error', 'Sengketa tidak dapat dibuka pada kontrak berstatus ' . $contractStatus . '.');
        }
        $v = new Validator($request->all(), [
            'category'    => 'required|in:progress_quality,payment,delay,addendum,retention_claim,other',
            'subject'     => 'required|string|min:5|max:191',
            'description' => 'required|string|min:10|max:3000',
            'priority'    => 'nullable|in:low,medium,high',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $d = $v->validated();
        $dupOpen = (int) db()->fetchValue(
            "SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND category = ? AND status NOT IN ('resolved','closed')",
            [(int) $ctx['contract']['id'], $d['category']],
            0
        );
        if ($dupOpen > 0) {
            back('error', 'Sudah terdapat tiket sengketa aktif untuk kategori yang sama pada kontrak ini.');
        }

        $now = now_str();
        $ticket = 'DSP-' . date('Y') . '-' . rand_alnum(6);
        $did = db()->insert('disputes', [
            'ticket_number' => $ticket,
            'contract_id'   => (int) $ctx['contract']['id'],
            'raised_by'     => (int) Auth::id(),
            'category'      => $d['category'],
            'subject'       => $d['subject'],
            'description'   => $d['description'],
            'priority'      => $d['priority'] ?: 'medium',
            'status'        => 'open',
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        (new NotificationService())->notifyAdmins('dispute.opened', "Tiket Sengketa Baru {$ticket}", "Sengketa baru dibuka pada proyek {$ctx['project']['title']}: {$d['subject']}.", 'App\\Models\\Dispute', $did);
        redirect(route('projects.room', [$code, 'tab' => 'komunikasi']), 'warning', "Tiket sengketa {$ticket} telah dibuka. Pencairan dana pada kontrak ini ditangguhkan sampai mediasi Admin selesai.");
    }

    public function replyDispute(Request $request, string $code, string $disputeId): never
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['contract']) {
            abort_http(404);
        }
        $dispute = db()->fetch('SELECT id, status FROM disputes WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $disputeId, (int) $ctx['contract']['id']]);
        if (!$dispute) {
            abort_http(404);
        }
        if (in_array((string) $dispute['status'], ['resolved', 'closed'], true)) {
            back('error', 'Tiket sengketa sudah ditutup dan tidak menerima tanggapan baru.');
        }
        $body = $request->string('body', '');
        if ($body === '') {
            back('error', 'Pesan tanggapan wajib diisi.');
        }
        if (mb_strlen($body) > 3000) {
            back('error', 'Pesan tanggapan maksimal 3.000 karakter.');
        }
        $now = now_str();
        db()->insert('dispute_messages', [
            'dispute_id'       => (int) $disputeId,
            'user_id'          => (int) Auth::id(),
            'message'          => $body,
            'is_internal_note' => 0,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);
        redirect(route('projects.room', [$code, 'tab' => 'komunikasi']), 'success', 'Tanggapan sengketa terkirim.');
    }

    public function printDocument(Request $request, string $code, string $type, ?string $invoiceId = null): string
    {
        $ctx = $this->authorizeProject($code);
        if (!$ctx['contract']) {
            abort_http(404, 'Kontrak SPK belum terbentuk.');
        }
        if (!in_array($type, ['spk', 'kwitansi', 'receipt', 'bast'], true)) {
            abort_http(404);
        }

        $cid = (int) $ctx['contract']['id'];
        $milestones = db()->fetchAll('SELECT * FROM milestones WHERE contract_id = ? ORDER BY sequence ASC', [$cid]);
        $invoice = $invoiceId ? db()->fetch('SELECT * FROM invoices WHERE id = ? AND contract_id = ? LIMIT 1', [(int) $invoiceId, $cid]) : null;
        if (in_array($type, ['kwitansi', 'receipt'], true)) {
            if (!$invoice) {
                abort_http(404, 'Invoice tidak ditemukan untuk kwitansi.');
            }
            if ((string) $invoice['status'] !== 'paid') {
                abort_http(403, 'Kwitansi pembayaran hanya tersedia untuk invoice yang sudah lunas.');
            }
        }
        $handovers = db()->fetchAll('SELECT * FROM handovers WHERE contract_id = ? ORDER BY id ASC', [$cid]);

        return view('proyek.print', array_merge($ctx, compact('type', 'milestones', 'invoice', 'handovers')));
    }
}
