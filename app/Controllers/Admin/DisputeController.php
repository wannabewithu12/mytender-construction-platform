<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AuditService;
use App\Services\ContractService;
use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;
use RuntimeException;

final class DisputeController
{
    public function index(Request $request): string
    {
        $db = db();
        $disputes = $db->fetchAll(
            "SELECT d.*, c.contract_number, c.client_id, p.code AS project_code, p.title AS project_title,
                    u.name AS raised_by_name, cp.company_name
             FROM disputes d
             JOIN contracts c ON c.id = d.contract_id
             JOIN projects p ON p.id = c.project_id
             JOIN users u ON u.id = d.raised_by
             JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             ORDER BY FIELD(d.status, 'open','under_review','awaiting_response','resolved','closed'), d.id DESC"
        );
        foreach ($disputes as &$d) {
            $d['messages'] = $db->fetchAll(
                'SELECT dm.*, u.name AS sender_name, u.role AS sender_role FROM dispute_messages dm JOIN users u ON u.id = dm.user_id WHERE dm.dispute_id = ? ORDER BY dm.id ASC',
                [(int) $d['id']]
            );
            $d['escrow_balance'] = ContractService::currentEscrowBalance((int) $d['contract_id']);
        }
        unset($d);

        return view('admin.disputes', compact('disputes'));
    }

    public function reply(Request $request, string $disputeId): never
    {
        $db = db();
        $dispute = $db->fetch('SELECT * FROM disputes WHERE id = ? LIMIT 1', [(int) $disputeId]);
        if (!$dispute) {
            abort_http(404);
        }
        if (in_array((string) $dispute['status'], ['resolved', 'closed'], true)) {
            back('error', 'Tiket sengketa sudah ditutup dan tidak dapat dibalas.');
        }

        $v = new Validator($request->all(), ['body' => 'required|string|min:2|max:3000']);
        if ($v->fails()) {
            back('error', 'Isi pesan mediasi wajib diisi.');
        }

        $now = now_str();
        $db->insert('dispute_messages', [
            'dispute_id'       => (int) $disputeId,
            'user_id'          => (int) Auth::id(),
            'message'          => $v->validated()['body'],
            'is_internal_note' => !empty($request->input('is_internal_note')) ? 1 : 0,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);

        if ($dispute['status'] === 'open') {
            $db->update('disputes', [
                'status'            => 'under_review',
                'assigned_admin_id' => (int) Auth::id(),
                'updated_at'        => $now,
            ], 'id = ?', [(int) $disputeId]);
        }

        redirect(route('admin.disputes.index'), 'success', 'Pesan mediasi berhasil dikirim.');
    }

    public function resolve(Request $request, string $disputeId): never
    {
        $db = db();
        $dispute = $db->fetch('SELECT * FROM disputes WHERE id = ? LIMIT 1', [(int) $disputeId]);
        if (!$dispute || in_array((string) $dispute['status'], ['resolved', 'closed'], true)) {
            back('error', 'Tiket sengketa sudah diselesaikan.');
        }

        $v = new Validator($request->all(), [
            'resolution'               => 'required|in:release_to_contractor,refund_to_client,partial_split,rework_required,no_action',
            'contractor_share_percent' => 'nullable|numeric|between:0,100',
            'transfer_reference'       => 'nullable|string|max:100',
            'resolution_notes'         => 'required|string|min:5|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $res = (string) $data['resolution'];
        if ($res === 'partial_split') {
            $rawShare = $data['contractor_share_percent'] ?? null;
            if ($rawShare === null || $rawShare === '' || (float) $rawShare < 1.0 || (float) $rawShare > 99.0) {
                back('error', 'Untuk resolusi Partial Split, persentase porsi kontraktor wajib diisi antara 1% hingga 99%.');
            }
            $sharePct = (float) $rawShare;
        } else {
            $sharePct = $res === 'release_to_contractor' ? 100.0 : 0.0;
        }
        $adminId = (int) Auth::id();
        $now = now_str();
        $notifyTargets = [];

        try {
            $db->transaction(function () use ($db, $disputeId, $res, $sharePct, $data, $adminId, $now, &$notifyTargets): void {
                // Lock contracts lebih dulu lalu disputes untuk mencegah TOCTOU double-resolution
                $dispLookup = $db->fetch('SELECT contract_id FROM disputes WHERE id = ? LIMIT 1', [(int) $disputeId]);
                if (!$dispLookup) {
                    throw new RuntimeException('Tiket sengketa tidak ditemukan.');
                }
                $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $dispLookup['contract_id']]);
                $lockedDispute = $db->fetch('SELECT * FROM disputes WHERE id = ? FOR UPDATE', [(int) $disputeId]);
                if (!$lockedDispute || in_array((string) $lockedDispute['status'], ['resolved', 'closed'], true)) {
                    throw new RuntimeException('Tiket sengketa sudah diselesaikan.');
                }

                $cp = $db->fetch('SELECT * FROM contractor_profiles WHERE id = ?', [(int) $contract['contractor_profile_id']]);
                $balance = ContractService::currentEscrowBalance((int) $contract['id']);
                $isFinancial = in_array($res, ['release_to_contractor', 'refund_to_client', 'partial_split'], true);

                // Cek apakah ada pembayaran Midtrans berstatus refund/chargeback agar tidak terjadi pencairan ganda ke kontraktor
                $refundCount = (int) $db->fetchValue(
                    "SELECT COUNT(*) FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.contract_id = ? AND p.transaction_status IN ('refund', 'partial_refund')",
                    [(int) $contract['id']],
                    0
                );
                if ($refundCount > 0 && in_array($res, ['release_to_contractor', 'partial_split'], true)) {
                    throw new RuntimeException('Tidak dapat mencairkan dana Escrow ke kontraktor karena terdapat transaksi Midtrans berstatus refund/chargeback pada kontrak ini. Gunakan resolusi Refund ke Klien atau selesaikan rekonsiliasi manual.');
                }

                if ($isFinancial && $balance <= 0.0) {
                    throw new RuntimeException('Resolusi finansial tidak dapat diproses karena saldo Escrow pada kontrak ini adalah Rp 0. Pilih resolusi non-finansial (rework_required / no_action).');
                }

                if ($balance > 0 && $isFinancial) {
                    $contractorAmt = round($balance * ($sharePct / 100), 2);
                    $clientRefund = round($balance - $contractorAmt, 2);
                    $running = $balance;
                    $customRef = trim((string) ($data['transfer_reference'] ?? ''));

                    if ($contractorAmt > 0) {
                        if (!$cp || empty($cp['bank_name']) || empty($cp['bank_account_number']) || empty($cp['bank_account_holder'])) {
                            throw new RuntimeException('Rekening bank kontraktor belum lengkap untuk menerima pencairan porsi sengketa.');
                        }
                        $disbId = $db->insert('disbursements', [
                            'disbursement_number'   => 'DSB/DSP/' . date('Y/m') . '/' . rand_alnum(6),
                            'contract_id'           => (int) $contract['id'],
                            'contractor_profile_id' => (int) $cp['id'],
                            'dispute_id'            => (int) $disputeId,
                            'type'                  => 'dispute_settlement',
                            'gross_amount'          => $contractorAmt,
                            'retention_deducted'    => 0.00,
                            'platform_fee'          => 0.00,
                            'net_amount'            => $contractorAmt,
                            'bank_name'             => (string) $cp['bank_name'],
                            'bank_account_number'   => (string) $cp['bank_account_number'],
                            'bank_account_holder'   => (string) $cp['bank_account_holder'],
                            'status'                => 'completed',
                            'processed_by'          => $adminId,
                            'processed_at'          => $now,
                            'transfer_reference'    => $customRef !== '' ? $customRef : ('DSP-SETTLE-' . $disputeId),
                            'created_at'            => $now,
                            'updated_at'            => $now,
                        ]);
                        $running = round($running - $contractorAmt, 2);
                        $db->insert('escrow_transactions', [
                            'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                            'contract_id'      => (int) $contract['id'],
                            'disbursement_id'  => $disbId,
                            'dispute_id'       => (int) $disputeId,
                            'type'             => 'release',
                            'direction'        => 'debit',
                            'amount'           => $contractorAmt,
                            'balance_after'    => $running,
                            'description'      => "Resolusi Sengketa {$lockedDispute['ticket_number']} ({$res}) — Porsi Kontraktor",
                            'created_by'       => $adminId,
                            'created_at'       => $now,
                        ]);
                    }

                    if ($clientRefund > 0) {
                        $running = round($running - $clientRefund, 2);
                        $db->insert('escrow_transactions', [
                            'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                            'contract_id'      => (int) $contract['id'],
                            'dispute_id'       => (int) $disputeId,
                            'type'             => 'refund',
                            'direction'        => 'debit',
                            'amount'           => $clientRefund,
                            'balance_after'    => $running,
                            'description'      => "Resolusi Sengketa {$lockedDispute['ticket_number']} ({$res}) — Refund Klien",
                            'created_by'       => $adminId,
                            'created_at'       => $now,
                        ]);
                    }

                    $unpaidFutureMs = (int) $db->fetchValue(
                        "SELECT COUNT(*) FROM milestones WHERE contract_id = ? AND status IN ('locked', 'awaiting_payment')",
                        [(int) $contract['id']],
                        0
                    );

                    // Sinkronkan status milestone, invoice, payment pending, addendum pending, retensi, kontrak, dan proyek
                    if ($res === 'release_to_contractor') {
                        $db->query(
                            "UPDATE milestones SET status = 'disbursed', disbursed_at = COALESCE(disbursed_at, ?), updated_at = ? WHERE contract_id = ? AND status IN ('funded', 'under_review', 'approved', 'disputed')",
                            [$now, $now, (int) $contract['id']]
                        );
                    } else {
                        $db->query(
                            "UPDATE milestones SET status = 'cancelled', updated_at = ? WHERE contract_id = ? AND status IN ('funded', 'under_review', 'approved', 'disputed')",
                            [$now, (int) $contract['id']]
                        );
                    }
                    $db->query(
                        "UPDATE milestones SET status = 'cancelled', updated_at = ? WHERE contract_id = ? AND status IN ('locked', 'awaiting_payment')",
                        [$now, (int) $contract['id']]
                    );
                    $db->query(
                        "UPDATE invoices SET status = 'cancelled', updated_at = ? WHERE contract_id = ? AND status IN ('unpaid', 'overdue')",
                        [$now, (int) $contract['id']]
                    );
                    $db->query(
                        "UPDATE payments p JOIN invoices i ON i.id = p.invoice_id SET p.transaction_status = 'expire', p.updated_at = ? WHERE i.contract_id = ? AND p.transaction_status = 'pending'",
                        [$now, (int) $contract['id']]
                    );
                    $db->query(
                        "UPDATE addenda SET status = 'cancelled', updated_at = ? WHERE contract_id = ? AND status = 'pending_approval'",
                        [$now, (int) $contract['id']]
                    );
                    $db->query(
                        "UPDATE retentions SET status = ?, released_at = ?, released_by = ?, updated_at = ? WHERE contract_id = ? AND status = 'held'",
                        [$res === 'release_to_contractor' ? 'released' : 'forfeited', $now, $adminId, $now, (int) $contract['id']]
                    );
                    // Tutup tiket sengketa lain yang masih terbuka pada kontrak yang sudah selesai/diterminasi
                    $db->query(
                        "UPDATE disputes SET status = 'closed', closed_at = ?, resolution = 'no_action', resolution_notes = COALESCE(resolution_notes, ?), updated_at = ? WHERE contract_id = ? AND id != ? AND status NOT IN ('resolved', 'closed')",
                        [$now, "Ditutup otomatis mengikuti putusan final {$lockedDispute['ticket_number']}.", $now, (int) $contract['id'], (int) $disputeId]
                    );

                    // Hanya tandai completed bila release_to_contractor dan tidak ada termin masa depan yang dibatalkan
                    $isTrueCompletion = ($res === 'release_to_contractor' && $unpaidFutureMs === 0);
                    $newContractStatus = $isTrueCompletion ? 'completed' : 'terminated';
                    $newProjectStatus = $isTrueCompletion ? 'closed' : 'cancelled';
                    $db->update('contracts', [
                        'status'             => $newContractStatus,
                        'completed_at'       => $isTrueCompletion ? $now : $contract['completed_at'],
                        'terminated_at'      => !$isTrueCompletion ? $now : $contract['terminated_at'],
                        'termination_reason' => !$isTrueCompletion ? ("Terminasi resolusi sengketa {$lockedDispute['ticket_number']}: " . mb_substr((string) $data['resolution_notes'], 0, 500)) : $contract['termination_reason'],
                        'updated_at'         => $now,
                    ], 'id = ?', [(int) $contract['id']]);
                    $db->update('projects', [
                        'status'       => $newProjectStatus,
                        'cancelled_at' => $newProjectStatus === 'cancelled' ? $now : null,
                        'updated_at'   => $now,
                    ], 'id = ?', [(int) $contract['project_id']]);
                    if ($isTrueCompletion && $cp && (string) $contract['status'] !== 'completed') {
                        $db->query('UPDATE contractor_profiles SET completed_projects_count = completed_projects_count + 1 WHERE id = ?', [(int) $cp['id']]);
                    }
                } elseif (!$isFinancial && (string) $contract['status'] === 'suspended' && $refundCount === 0) {
                    // Jika kontrak sempat disuspend tanpa refund Midtrans dan tidak ada sengketa aktif lainnya, aktifkan kembali
                    $otherOpen = (int) $db->fetchValue(
                        "SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND id != ? AND status NOT IN ('resolved', 'closed')",
                        [(int) $contract['id'], (int) $disputeId],
                        0
                    );
                    if ($otherOpen === 0) {
                        $db->update('contracts', ['status' => 'active', 'updated_at' => $now], 'id = ?', [(int) $contract['id']]);
                    }
                }

                $db->update('disputes', [
                    'status'                   => 'resolved',
                    'assigned_admin_id'        => $adminId,
                    'resolution'               => $res,
                    'contractor_share_percent' => $res === 'partial_split' ? $sharePct : null,
                    'resolution_notes'         => $data['resolution_notes'],
                    'resolved_at'              => $now,
                    'updated_at'               => $now,
                ], 'id = ?', [(int) $disputeId]);

                AuditService::record('dispute.resolved', 'App\\Models\\Dispute', (int) $disputeId, ['status' => $lockedDispute['status']], [
                    'status'     => 'resolved',
                    'resolution' => $res,
                ], "Putusan sengketa {$lockedDispute['ticket_number']}: {$res}.");

                $notifyTargets[] = ['user_id' => (int) $contract['client_id'], 'ticket' => (string) $lockedDispute['ticket_number']];
                if ($cp) {
                    $notifyTargets[] = ['user_id' => (int) $cp['user_id'], 'ticket' => (string) $lockedDispute['ticket_number']];
                }
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        $notifier = new NotificationService();
        foreach ($notifyTargets as $t) {
            $notifier->notifyUserById($t['user_id'], 'dispute.resolved', "Putusan Sengketa {$t['ticket']}", "Admin telah menetapkan putusan ({$res}): {$data['resolution_notes']}", 'App\\Models\\Dispute', (int) $disputeId);
        }

        redirect(route('admin.disputes.index'), 'success', "Sengketa {$dispute['ticket_number']} berhasil diselesaikan.");
    }
}
