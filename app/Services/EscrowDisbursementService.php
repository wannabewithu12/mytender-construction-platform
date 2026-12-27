<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Pencairan dana termin, addendum, pelepasan retensi, dan penyelesaian finansial sengketa (ALG-08 & ALG-09).
 */
final class EscrowDisbursementService
{
    public function disburseMilestone(int $milestoneId, int $adminUserId, ?string $transferRef = null, ?string $notes = null): array
    {
        $db = db();
        $notifyData = null;

        $result = $db->transaction(function () use ($db, $milestoneId, $adminUserId, $transferRef, $notes, &$notifyData): array {
            // Hierarki lock konsisten: contracts -> milestones
            $msLookup = $db->fetch('SELECT contract_id FROM milestones WHERE id = ? LIMIT 1', [$milestoneId]);
            if (!$msLookup) {
                throw new RuntimeException('Termin tidak ditemukan.');
            }
            $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $msLookup['contract_id']]);
            if (!$contract) {
                throw new RuntimeException('Kontrak tidak ditemukan.');
            }
            if (in_array((string) $contract['status'], ['terminated', 'suspended'], true)) {
                throw new RuntimeException('Pencairan tidak dapat diproses karena kontrak berstatus ' . $contract['status'] . '.');
            }

            $ms = $db->fetch('SELECT * FROM milestones WHERE id = ? FOR UPDATE', [$milestoneId]);
            if (!$ms || $ms['status'] !== 'approved') {
                throw new RuntimeException('Termin belum disetujui klien atau sudah dicairkan.');
            }

            // Cek sengketa aktif (BR-09) & status refund/chargeback Midtrans
            $openDispute = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND status NOT IN ('resolved','closed')",
                [(int) $contract['id']],
                0
            );
            if ($openDispute > 0) {
                throw new RuntimeException('Pencairan ditangguhkan karena masih terdapat tiket sengketa aktif pada kontrak ini (BR-09).');
            }
            $this->assertNoRefundedPayments((int) $contract['id']);

            $cp = $db->fetch('SELECT * FROM contractor_profiles WHERE id = ?', [(int) $contract['contractor_profile_id']]);
            if (!$cp || empty($cp['bank_name']) || empty($cp['bank_account_number']) || empty($cp['bank_account_holder'])) {
                throw new RuntimeException('Rekening bank kontraktor belum lengkap. Kontraktor wajib melengkapi data bank terlebih dahulu.');
            }

            $gross = round((float) $ms['amount'], 2);
            $feePct = (float) $contract['platform_fee_percent'];
            $fee = round($gross * ($feePct / 100), 2);
            $now = now_str();

            // Potongan retensi pada termin handover (jika belum ada retensi held)
            $retentionDeducted = 0.00;
            $retentionId = null;
            if ($ms['type'] === 'handover' && (float) $contract['retention_percent'] > 0) {
                $existingRet = $db->fetch('SELECT * FROM retentions WHERE contract_id = ? LIMIT 1', [(int) $contract['id']]);
                if (!$existingRet) {
                    $retAmount = round((float) $contract['current_value'] * ((float) $contract['retention_percent'] / 100), 2);
                    if ($retAmount > 0) {
                        if (($gross - $fee - $retAmount) < 0) {
                            throw new RuntimeException(
                                'Nominal termin serah terima (' . rupiah($gross) . ') tidak cukup menutup biaya platform (' . rupiah($fee) . ') dan dana retensi (' . rupiah($retAmount) . '). Selesaikan penyesuaian melalui mediasi Admin.'
                            );
                        }
                        $retentionDeducted = $retAmount;
                        $retDays = max(1, (int) $contract['retention_days']);
                        $phoHandover = $db->fetch(
                            "SELECT id FROM handovers WHERE contract_id = ? AND type = 'pho' AND status = 'signed' ORDER BY id DESC LIMIT 1",
                            [(int) $contract['id']]
                        );
                        $retentionId = $db->insert('retentions', [
                            'contract_id'    => (int) $contract['id'],
                            'handover_id'    => $phoHandover ? (int) $phoHandover['id'] : null,
                            'percent'        => (float) $contract['retention_percent'],
                            'amount'         => $retAmount,
                            'held_at'        => $now,
                            'release_due_at' => now_str($retDays * 86400),
                            'status'         => 'held',
                            'created_at'     => $now,
                            'updated_at'     => $now,
                        ]);
                    }
                }
            }

            // ALG-08: net = gross - retention_deducted - platform_fee
            $net = round($gross - $retentionDeducted - $fee, 2);
            if ($net < 0) {
                throw new RuntimeException('Nominal bersih pencairan tidak boleh negatif.');
            }

            $requiredBalance = round($net + $fee + $retentionDeducted, 2);
            $prevBalance = ContractService::currentEscrowBalance((int) $contract['id']);
            if ($prevBalance + 0.0001 < $requiredBalance) {
                throw new RuntimeException('Saldo Escrow kontrak (' . rupiah($prevBalance) . ') tidak mencukupi untuk pencairan + retensi sebesar ' . rupiah($requiredBalance) . '.');
            }

            $disbNumber = 'DSB/MYT/' . date('Y/m') . '/' . rand_alnum(6);
            $disbId = $db->insert('disbursements', [
                'disbursement_number'   => $disbNumber,
                'contract_id'           => (int) $contract['id'],
                'contractor_profile_id' => (int) $cp['id'],
                'milestone_id'          => $milestoneId,
                'retention_id'          => $retentionDeducted > 0 ? $retentionId : null,
                'type'                  => 'milestone',
                'gross_amount'          => $gross,
                'retention_deducted'    => $retentionDeducted,
                'platform_fee'          => $fee,
                'net_amount'            => $net,
                'bank_name'             => (string) $cp['bank_name'],
                'bank_account_number'   => (string) $cp['bank_account_number'],
                'bank_account_holder'   => (string) $cp['bank_account_holder'],
                'status'                => 'completed',
                'processed_by'          => $adminUserId,
                'processed_at'          => $now,
                'transfer_reference'    => $transferRef ?: ('TRF-' . date('YmdHis')),
                'notes'                 => $notes,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            $db->update('milestones', [
                'status'       => 'disbursed',
                'disbursed_at' => $now,
                'updated_at'   => $now,
            ], 'id = ?', [$milestoneId]);

            // Catat mutasi ledger Escrow terpisah untuk payout kontraktor (release) dan biaya platform (platform_fee)
            $runningBalance = $prevBalance;
            if ($net > 0) {
                $runningBalance = round($runningBalance - $net, 2);
                $db->insert('escrow_transactions', [
                    'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                    'contract_id'      => (int) $contract['id'],
                    'milestone_id'     => $milestoneId,
                    'disbursement_id'  => $disbId,
                    'type'             => 'release',
                    'direction'        => 'debit',
                    'amount'           => $net,
                    'balance_after'    => $runningBalance,
                    'description'      => "Pencairan bersih {$ms['name']} ke {$cp['company_name']} ({$disbNumber})",
                    'created_by'       => $adminUserId,
                    'created_at'       => $now,
                ]);
            }
            if ($fee > 0) {
                $runningBalance = round($runningBalance - $fee, 2);
                $db->insert('escrow_transactions', [
                    'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                    'contract_id'      => (int) $contract['id'],
                    'milestone_id'     => $milestoneId,
                    'disbursement_id'  => $disbId,
                    'type'             => 'platform_fee',
                    'direction'        => 'debit',
                    'amount'           => $fee,
                    'balance_after'    => $runningBalance,
                    'description'      => "Biaya layanan platform ({$feePct}%) atas {$ms['name']} ({$disbNumber})",
                    'created_by'       => $adminUserId,
                    'created_at'       => $now,
                ]);
            }

            // Buka termin berikutnya yang masih locked & terbitkan invoicenya
            $nextMs = $db->fetch(
                "SELECT * FROM milestones WHERE contract_id = ? AND status = 'locked' ORDER BY sequence ASC LIMIT 1",
                [(int) $contract['id']]
            );
            if ($nextMs) {
                $db->update('milestones', [
                    'status'     => 'awaiting_payment',
                    'due_date'   => today_str((int) $db->setting('invoice_due_days', 7)),
                    'updated_at' => $now,
                ], 'id = ?', [(int) $nextMs['id']]);
                (new ContractService())->issueMilestoneInvoice((int) $contract['id'], (int) $nextMs['id']);
            } elseif ($ms['type'] === 'handover' && $retentionDeducted <= 0.0) {
                // Jika retensi 0% dan seluruh termin + addendum positif sudah lunas & cair, selesaikan kontrak
                $this->maybeCompleteContractIfSettled($contract, (int) $cp['id'], $now);
            }

            AuditService::record('disbursement.milestone', 'App\\Models\\Disbursement', $disbId, null, [
                'milestone_id'       => $milestoneId,
                'net_amount'         => $net,
                'platform_fee'       => $fee,
                'retention_deducted' => $retentionDeducted,
            ], "Pencairan {$disbNumber} untuk {$ms['name']}.", $adminUserId, 'admin');

            $notifyData = [
                'user_id'             => (int) $cp['user_id'],
                'disbursement_id'     => $disbId,
                'disbursement_number' => $disbNumber,
                'net_amount'          => $net,
                'bank_name'           => (string) $cp['bank_name'],
                'bank_account_number' => (string) $cp['bank_account_number'],
            ];

            return ['disbursement_id' => $disbId, 'disbursement_number' => $disbNumber, 'net_amount' => $net];
        });

        if ($notifyData !== null) {
            (new NotificationService())->notifyUserById(
                $notifyData['user_id'],
                'disbursement.completed',
                'Dana Termin Berhasil Dicairkan',
                "Pencairan {$notifyData['disbursement_number']} sebesar " . rupiah($notifyData['net_amount']) . " (bersih) telah ditransfer ke rekening {$notifyData['bank_name']} {$notifyData['bank_account_number']}.",
                'App\\Models\\Disbursement',
                $notifyData['disbursement_id']
            );
        }

        return $result;
    }

    public function disburseAddendum(int $addendumId, int $adminUserId, ?string $transferRef = null): array
    {
        $db = db();
        $notifyData = null;

        $result = $db->transaction(function () use ($db, $addendumId, $adminUserId, $transferRef, &$notifyData): array {
            $addLookup = $db->fetch('SELECT contract_id FROM addenda WHERE id = ? LIMIT 1', [$addendumId]);
            if (!$addLookup) {
                throw new RuntimeException('Addendum tidak ditemukan.');
            }
            $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $addLookup['contract_id']]);
            if (!$contract) {
                throw new RuntimeException('Kontrak tidak ditemukan.');
            }
            if (in_array((string) $contract['status'], ['terminated', 'suspended'], true)) {
                throw new RuntimeException('Pencairan addendum ditangguhkan karena kontrak berstatus ' . $contract['status'] . '.');
            }

            // Cek sengketa aktif (BR-09) & status refund/chargeback Midtrans
            $openDispute = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND status NOT IN ('resolved','closed')",
                [(int) $contract['id']],
                0
            );
            if ($openDispute > 0) {
                throw new RuntimeException('Pencairan addendum ditangguhkan karena masih terdapat tiket sengketa aktif pada kontrak ini (BR-09).');
            }
            $this->assertNoRefundedPayments((int) $contract['id']);

            $addendum = $db->fetch('SELECT * FROM addenda WHERE id = ? FOR UPDATE', [$addendumId]);
            if (!$addendum || $addendum['status'] !== 'approved' || (float) $addendum['value_change'] <= 0) {
                throw new RuntimeException('Addendum tidak memenuhi syarat pencairan.');
            }
            $existing = $db->fetch("SELECT id FROM disbursements WHERE addendum_id = ? AND type = 'addendum' LIMIT 1", [$addendumId]);
            if ($existing) {
                throw new RuntimeException('Addendum ini sudah dicairkan sebelumnya.');
            }
            $paidInv = $db->fetch("SELECT * FROM invoices WHERE addendum_id = ? AND status = 'paid' LIMIT 1", [$addendumId]);
            if (!$paidInv) {
                throw new RuntimeException('Invoice addendum belum dilunasi klien.');
            }

            $cp = $db->fetch('SELECT * FROM contractor_profiles WHERE id = ?', [(int) $contract['contractor_profile_id']]);
            if (!$cp || empty($cp['bank_name']) || empty($cp['bank_account_number']) || empty($cp['bank_account_holder'])) {
                throw new RuntimeException('Rekening bank kontraktor belum lengkap.');
            }

            $gross = round((float) $paidInv['total_amount'], 2);
            $feePct = (float) $contract['platform_fee_percent'];
            $fee = round($gross * ($feePct / 100), 2);
            $net = round($gross - $fee, 2);
            $prevBalance = ContractService::currentEscrowBalance((int) $contract['id']);
            if ($prevBalance + 0.0001 < $gross) {
                throw new RuntimeException('Saldo Escrow tidak mencukupi.');
            }

            $now = now_str();
            $disbNumber = 'DSB/ADD/' . date('Y/m') . '/' . rand_alnum(6);
            $disbId = $db->insert('disbursements', [
                'disbursement_number'   => $disbNumber,
                'contract_id'           => (int) $contract['id'],
                'contractor_profile_id' => (int) $cp['id'],
                'addendum_id'           => $addendumId,
                'type'                  => 'addendum',
                'gross_amount'          => $gross,
                'retention_deducted'    => 0.00,
                'platform_fee'          => $fee,
                'net_amount'            => $net,
                'bank_name'             => (string) $cp['bank_name'],
                'bank_account_number'   => (string) $cp['bank_account_number'],
                'bank_account_holder'   => (string) $cp['bank_account_holder'],
                'status'                => 'completed',
                'processed_by'          => $adminUserId,
                'processed_at'          => $now,
                'transfer_reference'    => $transferRef ?: ('TRF-ADD-' . date('YmdHis')),
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            $runningBalance = $prevBalance;
            if ($net > 0) {
                $runningBalance = round($runningBalance - $net, 2);
                $db->insert('escrow_transactions', [
                    'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                    'contract_id'      => (int) $contract['id'],
                    'disbursement_id'  => $disbId,
                    'type'             => 'release',
                    'direction'        => 'debit',
                    'amount'           => $net,
                    'balance_after'    => $runningBalance,
                    'description'      => "Pencairan bersih Addendum {$addendum['addendum_number']} ke {$cp['company_name']}",
                    'created_by'       => $adminUserId,
                    'created_at'       => $now,
                ]);
            }
            if ($fee > 0) {
                $runningBalance = round($runningBalance - $fee, 2);
                $db->insert('escrow_transactions', [
                    'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                    'contract_id'      => (int) $contract['id'],
                    'disbursement_id'  => $disbId,
                    'type'             => 'platform_fee',
                    'direction'        => 'debit',
                    'amount'           => $fee,
                    'balance_after'    => $runningBalance,
                    'description'      => "Biaya layanan platform ({$feePct}%) atas Addendum {$addendum['addendum_number']}",
                    'created_by'       => $adminUserId,
                    'created_at'       => $now,
                ]);
            }

            // Jika seluruh termin & addendum positif sudah cair dan tidak ada retensi tertahan (mis. kontrak retensi 0%), selesaikan kontrak otomatis
            $this->maybeCompleteContractIfSettled($contract, (int) $cp['id'], $now);

            AuditService::record('disbursement.addendum', 'App\\Models\\Disbursement', $disbId, null, [
                'addendum_id'  => $addendumId,
                'net_amount'   => $net,
                'platform_fee' => $fee,
            ], "Pencairan Addendum {$addendum['addendum_number']} ({$disbNumber}).", $adminUserId, 'admin');

            $notifyData = [
                'user_id'             => (int) $cp['user_id'],
                'disbursement_id'     => $disbId,
                'disbursement_number' => $disbNumber,
                'addendum_number'     => (string) $addendum['addendum_number'],
                'net_amount'          => $net,
                'bank_name'           => (string) $cp['bank_name'],
                'bank_account_number' => (string) $cp['bank_account_number'],
            ];

            return ['disbursement_id' => $disbId, 'disbursement_number' => $disbNumber, 'net_amount' => $net];
        });

        if ($notifyData !== null) {
            (new NotificationService())->notifyUserById(
                $notifyData['user_id'],
                'disbursement.addendum',
                'Dana Addendum Berhasil Dicairkan',
                "Pencairan Addendum {$notifyData['addendum_number']} ({$notifyData['disbursement_number']}) sebesar " . rupiah($notifyData['net_amount']) . " telah ditransfer ke {$notifyData['bank_name']} {$notifyData['bank_account_number']}.",
                'App\\Models\\Disbursement',
                $notifyData['disbursement_id']
            );
        }

        return $result;
    }

    public function releaseRetention(int $retentionId, int $adminUserId, ?string $transferRef = null): array
    {
        $db = db();
        $notifyData = null;

        $result = $db->transaction(function () use ($db, $retentionId, $adminUserId, $transferRef, &$notifyData): array {
            $retLookup = $db->fetch('SELECT contract_id FROM retentions WHERE id = ? LIMIT 1', [$retentionId]);
            if (!$retLookup) {
                throw new RuntimeException('Data retensi tidak ditemukan.');
            }
            $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $retLookup['contract_id']]);
            if (!$contract) {
                throw new RuntimeException('Kontrak tidak ditemukan.');
            }
            if (in_array((string) $contract['status'], ['terminated', 'suspended'], true)) {
                throw new RuntimeException('Pelepasan retensi tidak dapat diproses pada kontrak berstatus ' . $contract['status'] . '.');
            }

            // Cek sengketa aktif (BR-09 — termasuk klaim cacat/retensi) & refund Midtrans
            $openDispute = (int) $db->fetchValue(
                "SELECT COUNT(*) FROM disputes WHERE contract_id = ? AND status NOT IN ('resolved','closed')",
                [(int) $contract['id']],
                0
            );
            if ($openDispute > 0) {
                throw new RuntimeException('Pelepasan retensi ditangguhkan karena masih terdapat tiket sengketa aktif pada kontrak ini (BR-09).');
            }
            $this->assertNoRefundedPayments((int) $contract['id']);

            $remainingMs = (int) $db->fetchValue("SELECT COUNT(*) FROM milestones WHERE contract_id = ? AND status NOT IN ('disbursed','cancelled')", [(int) $contract['id']], 0);
            $unsettledAddenda = $this->countUnsettledPositiveAddenda((int) $contract['id']);
            if ($remainingMs > 0 || $unsettledAddenda > 0) {
                throw new RuntimeException('Retensi belum dapat dilepas karena masih ada termin atau addendum kerja tambah yang belum lunas/dicairkan.');
            }

            $ret = $db->fetch('SELECT * FROM retentions WHERE id = ? FOR UPDATE', [$retentionId]);
            if (!$ret || $ret['status'] !== 'held') {
                throw new RuntimeException('Dana retensi tidak berstatus ditahan (held).');
            }

            // Wajib BAST II (FHO) ditandatangani kedua pihak ATAU masa pemeliharaan telah berakhir
            $signedFho = $db->fetch(
                "SELECT id FROM handovers WHERE contract_id = ? AND type = 'fho' AND status = 'signed' LIMIT 1",
                [(int) $contract['id']]
            );
            $dueTs = strtotime((string) $ret['release_due_at']);
            if (!$signedFho && ($dueTs === false || $dueTs > time())) {
                throw new RuntimeException(
                    'Retensi belum dapat dilepas: BAST II (FHO) belum ditandatangani kedua pihak dan masa pemeliharaan belum berakhir (' . tgl((string) $ret['release_due_at']) . ').'
                );
            }

            $cp = $db->fetch('SELECT * FROM contractor_profiles WHERE id = ?', [(int) $contract['contractor_profile_id']]);
            if (!$cp || empty($cp['bank_name']) || empty($cp['bank_account_number']) || empty($cp['bank_account_holder'])) {
                throw new RuntimeException('Rekening bank kontraktor belum lengkap.');
            }

            $gross = round((float) $ret['amount'], 2);
            $prevBalance = ContractService::currentEscrowBalance((int) $contract['id']);
            if ($prevBalance + 0.0001 < $gross) {
                throw new RuntimeException('Saldo Escrow tidak mencukupi untuk pelepasan retensi.');
            }

            $now = now_str();
            $disbNumber = 'DSB/RET/' . date('Y/m') . '/' . rand_alnum(6);
            $disbId = $db->insert('disbursements', [
                'disbursement_number'   => $disbNumber,
                'contract_id'           => (int) $contract['id'],
                'contractor_profile_id' => (int) $cp['id'],
                'retention_id'          => $retentionId,
                'type'                  => 'retention',
                'gross_amount'          => $gross,
                'retention_deducted'    => 0.00,
                'platform_fee'          => 0.00,
                'net_amount'            => $gross,
                'bank_name'             => (string) $cp['bank_name'],
                'bank_account_number'   => (string) $cp['bank_account_number'],
                'bank_account_holder'   => (string) $cp['bank_account_holder'],
                'status'                => 'completed',
                'processed_by'          => $adminUserId,
                'processed_at'          => $now,
                'transfer_reference'    => $transferRef ?: ('TRF-RET-' . date('YmdHis')),
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            $db->update('retentions', [
                'status'      => 'released',
                'released_at' => $now,
                'released_by' => $adminUserId,
                'updated_at'  => $now,
            ], 'id = ?', [$retentionId]);

            $db->update('contracts', [
                'status'       => 'completed',
                'completed_at' => $now,
                'updated_at'   => $now,
            ], 'id = ?', [(int) $contract['id']]);
            $db->update('projects', ['status' => 'closed', 'updated_at' => $now], 'id = ?', [(int) $contract['project_id']]);
            $db->query('UPDATE contractor_profiles SET completed_projects_count = completed_projects_count + 1 WHERE id = ?', [(int) $cp['id']]);

            $newBalance = round($prevBalance - $gross, 2);
            $db->insert('escrow_transactions', [
                'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                'contract_id'      => (int) $contract['id'],
                'disbursement_id'  => $disbId,
                'retention_id'     => $retentionId,
                'type'             => 'retention_release',
                'direction'        => 'debit',
                'amount'           => $gross,
                'balance_after'    => $newBalance,
                'description'      => "Pelepasan Dana Retensi {$contract['contract_number']} ke {$cp['company_name']}",
                'created_by'       => $adminUserId,
                'created_at'       => $now,
            ]);

            AuditService::record('retention.released', 'App\\Models\\Retention', $retentionId, ['status' => 'held'], [
                'status' => 'released',
                'amount' => $gross,
            ], "Retensi {$contract['contract_number']} dilepas.", $adminUserId, 'admin');

            $notifyData = [
                'user_id'         => (int) $cp['user_id'],
                'contract_id'     => (int) $contract['id'],
                'contract_number' => (string) $contract['contract_number'],
                'percent'         => (float) $ret['percent'],
                'amount'          => $gross,
            ];

            return ['disbursement_id' => $disbId, 'disbursement_number' => $disbNumber, 'amount' => $gross];
        });

        if ($notifyData !== null) {
            $pctStr = rtrim(rtrim(number_format($notifyData['percent'], 2, ',', '.'), '0'), ',');
            (new NotificationService())->notifyUserById(
                $notifyData['user_id'],
                'disbursement.retention',
                "Dana Retensi {$pctStr}% Telah Dilepas",
                "Dana retensi sebesar " . rupiah($notifyData['amount']) . " untuk kontrak {$notifyData['contract_number']} telah ditransfer dan proyek dinyatakan selesai.",
                'App\\Models\\Contract',
                $notifyData['contract_id']
            );
        }

        return $result;
    }

    /**
     * Selesaikan kontrak secara otomatis apabila seluruh termin & addendum positif sudah cair
     * dan tidak ada dana retensi yang sedang ditahan (mis. kontrak dengan retention_percent = 0).
     *
     * @param array<string, mixed> $contract
     */
    private function maybeCompleteContractIfSettled(array $contract, int $contractorProfileId, string $now): void
    {
        if ((string) ($contract['status'] ?? '') === 'completed') {
            return;
        }
        $db = db();
        $cid = (int) $contract['id'];
        $hasHeldRetention = (int) $db->fetchValue("SELECT COUNT(*) FROM retentions WHERE contract_id = ? AND status = 'held'", [$cid], 0);
        $remainingMs = (int) $db->fetchValue("SELECT COUNT(*) FROM milestones WHERE contract_id = ? AND status NOT IN ('disbursed','cancelled')", [$cid], 0);
        $unsettledAddenda = $this->countUnsettledPositiveAddenda($cid);
        if ($hasHeldRetention === 0 && $remainingMs === 0 && $unsettledAddenda === 0 && (float) ($contract['retention_percent'] ?? 0) <= 0.0) {
            $db->update('contracts', ['status' => 'completed', 'completed_at' => $now, 'updated_at' => $now], 'id = ?', [$cid]);
            $db->update('projects', ['status' => 'closed', 'updated_at' => $now], 'id = ?', [(int) $contract['project_id']]);
            $db->query('UPDATE contractor_profiles SET completed_projects_count = completed_projects_count + 1 WHERE id = ?', [$contractorProfileId]);
        }
    }

    private function assertNoRefundedPayments(int $contractId): void
    {
        $refundCount = (int) db()->fetchValue(
            "SELECT COUNT(*) FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.contract_id = ? AND p.transaction_status IN ('refund', 'partial_refund')",
            [$contractId],
            0
        );
        if ($refundCount > 0) {
            throw new RuntimeException('Pencairan ditangguhkan karena terdapat transaksi Midtrans berstatus refund/chargeback pada kontrak ini. Lakukan rekonsiliasi Escrow terlebih dahulu.');
        }
    }

    private function countUnsettledPositiveAddenda(int $contractId): int
    {
        return (int) db()->fetchValue(
            "SELECT COUNT(*) FROM addenda a
             WHERE a.contract_id = ?
               AND a.status = 'approved'
               AND a.value_change > 0
               AND NOT EXISTS (
                   SELECT 1 FROM disbursements d WHERE d.addendum_id = a.id AND d.type = 'addendum' AND d.status = 'completed'
               )",
            [$contractId],
            0
        );
    }
}
