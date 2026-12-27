<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Orkestrasi atomik penetapan pemenang tender (ALG-05), persetujuan Direct Booking,
 * pembentukan SPK, jadwal termin dengan penyerapan residu (ALG-06), penerbitan invoice,
 * serta persetujuan addendum dua arah (termasuk addendum negatif).
 */
final class ContractService
{
    public function generateProjectCode(): string
    {
        for ($i = 0; $i < 8; $i++) {
            $code = 'PRJ-' . date('Y') . '-' . strtoupper(rand_alnum(6));
            if ((int) db()->fetchValue('SELECT COUNT(*) FROM projects WHERE code = ?', [$code], 0) === 0) {
                return $code;
            }
        }
        return 'PRJ-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }

    /**
     * Penetapan pemenang Open Tender secara atomik dengan row lock (ALG-05).
     *
     * @return array<string, mixed> Contract row
     */
    public function awardTender(int $tenderId, int $winningBidId, ?int $paymentSchemeId = null): array
    {
        $db = db();
        $notifyData = null;

        $contract = $db->transaction(function () use ($db, $tenderId, $winningBidId, $paymentSchemeId, &$notifyData): array {
            $tender = $db->fetch('SELECT * FROM tenders WHERE id = ? FOR UPDATE', [$tenderId]);
            if (!$tender) {
                throw new RuntimeException('Tender tidak ditemukan.');
            }
            if (!in_array((string) $tender['status'], ['published', 'evaluation'], true)) {
                throw new RuntimeException('Tender ini tidak dapat ditetapkan pemenangnya (status: ' . $tender['status'] . ').');
            }
            if ((string) $tender['status'] === 'published' && !empty($tender['bid_deadline']) && strtotime((string) $tender['bid_deadline']) > time()) {
                throw new RuntimeException('Penawaran masih berstatus tertutup (sealed bid) hingga batas waktu ' . tgl((string) $tender['bid_deadline'], true) . '.');
            }

            $project = $db->fetch('SELECT * FROM projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [(int) $tender['project_id']]);
            if (!$project || (string) $project['status'] !== 'procurement') {
                throw new RuntimeException('Proyek tidak aktif atau sudah bukan tahap pengadaan.');
            }

            $existingContract = $db->fetch('SELECT id FROM contracts WHERE project_id = ? LIMIT 1', [(int) $tender['project_id']]);
            if ($existingContract) {
                throw new RuntimeException('Proyek ini sudah memiliki kontrak SPK.');
            }

            $bid = $db->fetch('SELECT * FROM bids WHERE id = ? AND tender_id = ? FOR UPDATE', [$winningBidId, $tenderId]);
            if (!$bid || !in_array((string) $bid['status'], ['submitted', 'shortlisted'], true)) {
                throw new RuntimeException('Penawaran yang dipilih tidak valid atau sudah ditarik.');
            }
            if ((float) ($bid['offered_price'] ?? 0) <= 0) {
                throw new RuntimeException('Nominal penawaran tidak valid.');
            }

            $cp = $db->fetch(
                "SELECT cp.user_id, cp.company_name FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.id = ? AND cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL LIMIT 1",
                [(int) $bid['contractor_profile_id']]
            );
            if (!$cp) {
                throw new RuntimeException('Kontraktor pemenang tidak aktif atau belum terverifikasi (BR-01).');
            }

            $now = now_str();
            // Tandai penawaran lain sebagai lost
            $db->query(
                "UPDATE bids SET status = 'lost', evaluated_at = ?, updated_at = ? WHERE tender_id = ? AND id != ? AND status IN ('submitted', 'shortlisted')",
                [$now, $now, $tenderId, $winningBidId]
            );
            // Tandai pemenang
            $db->update('bids', ['status' => 'won', 'evaluated_at' => $now, 'updated_at' => $now], 'id = ?', [$winningBidId]);
            // Perbarui tender
            $db->update('tenders', [
                'status'         => 'awarded',
                'awarded_bid_id' => $winningBidId,
                'awarded_at'     => $now,
                'closed_at'      => $now,
                'updated_at'     => $now,
            ], 'id = ?', [$tenderId]);

            $contract = $this->createContract(
                projectId: (int) $tender['project_id'],
                contractorProfileId: (int) $bid['contractor_profile_id'],
                source: 'tender',
                value: (float) $bid['offered_price'],
                durationDays: max(7, (int) $bid['duration_days']),
                bidId: $winningBidId,
                bookingId: null,
                paymentSchemeId: $paymentSchemeId
            );

            AuditService::record('tender.awarded', 'App\\Models\\Tender', $tenderId, null, [
                'winning_bid_id' => $winningBidId,
                'contract_id'    => $contract['id'],
            ], "Pemenang tender {$tender['tender_number']} ditetapkan.");

            $notifyData = [
                'user_id'         => (int) $cp['user_id'],
                'tender_number'   => (string) $tender['tender_number'],
                'contract_number' => (string) $contract['contract_number'],
                'contract_id'     => (int) $contract['id'],
            ];

            return $contract;
        });

        // Notifikasi dikirim setelah transaksi commit agar tidak menahan row lock DB
        if ($notifyData !== null) {
            (new NotificationService())->notifyUserById(
                $notifyData['user_id'],
                'bid.won',
                'Selamat! Penawaran Anda Menang Tender',
                "Penawaran Anda pada {$notifyData['tender_number']} ditetapkan sebagai pemenang. Kontrak {$notifyData['contract_number']} telah terbit.",
                'App\\Models\\Contract',
                $notifyData['contract_id']
            );
        }

        return $contract;
    }

    /**
     * Persetujuan Direct Booking oleh Klien secara atomik -> membentuk SPK & Invoice Termin 1.
     *
     * @return array<string, mixed>
     */
    public function acceptBooking(
        int $bookingId,
        ?int $paymentSchemeId = null,
        ?float $expectedQuotedPrice = null,
        ?string $expectedQuotedAt = null
    ): array {
        $db = db();
        $notifyData = null;

        $contract = $db->transaction(function () use ($db, $bookingId, $paymentSchemeId, $expectedQuotedPrice, $expectedQuotedAt, &$notifyData): array {
            $booking = $db->fetch('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
            if (!$booking || $booking['status'] !== 'quoted') {
                throw new RuntimeException('Direct Booking belum memiliki penawaran harga atau sudah diproses.');
            }
            if ((float) ($booking['quoted_price'] ?? 0) <= 0) {
                throw new RuntimeException('Nominal penawaran kontraktor tidak valid.');
            }
            if ($expectedQuotedPrice !== null && abs((float) $booking['quoted_price'] - $expectedQuotedPrice) > 0.01) {
                throw new RuntimeException('Nominal penawaran kontraktor telah berubah (' . rupiah($booking['quoted_price']) . '). Silakan muat ulang halaman dan tinjau ulang sebelum menyetujui.');
            }
            if ($expectedQuotedAt !== null && trim($expectedQuotedAt) !== '' && (string) ($booking['quoted_at'] ?? '') !== trim($expectedQuotedAt)) {
                throw new RuntimeException('Penawaran kontraktor baru saja diperbarui. Silakan muat ulang halaman dan tinjau penawaran terbaru sebelum menyetujui.');
            }

            $project = $db->fetch('SELECT * FROM projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [(int) $booking['project_id']]);
            if (!$project) {
                throw new RuntimeException('Proyek Direct Booking tidak ditemukan atau telah dihapus.');
            }
            $existingContract = $db->fetch('SELECT id FROM contracts WHERE project_id = ? LIMIT 1', [(int) $booking['project_id']]);
            if ($existingContract) {
                throw new RuntimeException('Proyek ini sudah memiliki kontrak SPK.');
            }

            $cp = $db->fetch(
                "SELECT cp.user_id FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.id = ? AND cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL LIMIT 1",
                [(int) $booking['contractor_profile_id']]
            );
            if (!$cp) {
                throw new RuntimeException('Kontraktor tidak aktif atau belum terverifikasi (BR-01).');
            }

            $now = now_str();
            $db->update('bookings', ['status' => 'accepted', 'responded_at' => $now, 'updated_at' => $now], 'id = ?', [$bookingId]);

            $contract = $this->createContract(
                projectId: (int) $booking['project_id'],
                contractorProfileId: (int) $booking['contractor_profile_id'],
                source: 'booking',
                value: (float) $booking['quoted_price'],
                durationDays: max(7, (int) ($booking['quoted_duration_days'] ?? 60)),
                bidId: null,
                bookingId: $bookingId,
                paymentSchemeId: $paymentSchemeId
            );

            AuditService::record('booking.accepted', 'App\\Models\\Booking', $bookingId, null, [
                'contract_id' => $contract['id'],
            ], "Direct Booking {$booking['booking_number']} disetujui.");

            $notifyData = [
                'user_id'         => (int) $cp['user_id'],
                'booking_number'  => (string) $booking['booking_number'],
                'contract_number' => (string) $contract['contract_number'],
                'contract_id'     => (int) $contract['id'],
            ];

            return $contract;
        });

        if ($notifyData !== null) {
            (new NotificationService())->notifyUserById(
                $notifyData['user_id'],
                'booking.accepted',
                'Penawaran Direct Booking Disetujui',
                "Klien menyetujui penawaran {$notifyData['booking_number']}. Kontrak {$notifyData['contract_number']} telah diterbitkan.",
                'App\\Models\\Contract',
                $notifyData['contract_id']
            );
        }

        return $contract;
    }

    /**
     * Factory kontrak SPK + pembentukan termin (ALG-06) + penerbitan Invoice Termin 1.
     *
     * @return array<string, mixed>
     */
    public function createContract(
        int $projectId,
        int $contractorProfileId,
        string $source,
        float $value,
        int $durationDays,
        ?int $bidId,
        ?int $bookingId,
        ?int $paymentSchemeId = null
    ): array {
        $db = db();
        $value = round($value, 2);
        if ($value <= 0) {
            throw new RuntimeException('Nilai kontrak harus lebih besar dari Rp 0.');
        }

        $project = $db->fetch('SELECT * FROM projects WHERE id = ? AND deleted_at IS NULL', [$projectId]);
        if (!$project) {
            throw new RuntimeException('Proyek tidak ditemukan.');
        }

        // Pilih skema pembayaran
        $scheme = null;
        if ($paymentSchemeId) {
            $scheme = $db->fetch('SELECT * FROM payment_schemes WHERE id = ? AND is_active = 1 LIMIT 1', [$paymentSchemeId]);
        }
        if (!$scheme) {
            $scheme = $db->fetch('SELECT * FROM payment_schemes WHERE is_default = 1 AND is_active = 1 LIMIT 1')
                ?: $db->fetch('SELECT * FROM payment_schemes WHERE is_active = 1 ORDER BY id ASC LIMIT 1');
        }
        if (!$scheme) {
            throw new RuntimeException('Skema pembayaran belum tersedia di database.');
        }

        $schemeItems = $db->fetchAll(
            'SELECT * FROM payment_scheme_items WHERE payment_scheme_id = ? ORDER BY sequence ASC',
            [(int) $scheme['id']]
        );
        if (empty($schemeItems)) {
            throw new RuntimeException('Detail termin pada skema pembayaran kosong.');
        }

        $totalPct = 0.0;
        foreach ($schemeItems as $si) {
            $totalPct += (float) $si['percentage'];
        }
        if (abs($totalPct - 100.0) > 0.01) {
            throw new RuntimeException('Total persentase termin pada skema pembayaran harus tepat 100% (saat ini ' . $totalPct . '%).');
        }

        $retentionPct = (float) $db->setting('retention_percent', (float) ($scheme['retention_percent'] ?? config('mytender.retention_percent', 5.0)));
        $retentionDays = (int) $db->setting('retention_days', (int) ($scheme['retention_days'] ?? config('mytender.retention_days', 30)));
        $platformFeePct = (float) $db->setting('platform_fee_percent', config('mytender.platform_fee_percent', 2.5));

        $startDate = $project['expected_start_date'] ?: today_str(7);
        $endDate = date('Y-m-d', strtotime($startDate . " +{$durationDays} days"));
        $contractNumber = 'SPK/MYT/' . date('Y/m') . '/' . rand_alnum(6);
        $now = now_str();

        $contractId = $db->insert('contracts', [
            'contract_number'        => $contractNumber,
            'project_id'             => $projectId,
            'client_id'              => (int) $project['client_id'],
            'contractor_profile_id'  => $contractorProfileId,
            'payment_scheme_id'      => (int) $scheme['id'],
            'source'                 => $source,
            'bid_id'                 => $bidId,
            'booking_id'             => $bookingId,
            'original_value'         => $value,
            'current_value'          => $value,
            'original_duration_days' => $durationDays,
            'current_duration_days'  => $durationDays,
            'start_date'             => $startDate,
            'end_date'               => $endDate,
            'retention_percent'      => $retentionPct,
            'retention_days'         => $retentionDays,
            'platform_fee_percent'   => $platformFeePct,
            'overall_progress'       => 0.00,
            'status'                 => 'pending_signature',
            'created_at'             => $now,
            'updated_at'             => $now,
        ]);

        $db->update('projects', ['status' => 'contracted', 'updated_at' => $now], 'id = ?', [$projectId]);

        // ALG-06: Pembentukan termin dengan penyerapan sisa pembulatan pada termin terakhir
        $remaining = round($value, 2);
        $totalItems = count($schemeItems);
        $firstMilestoneId = null;

        foreach ($schemeItems as $idx => $item) {
            $isFirst = ($idx === 0);
            $isLast = ($idx === $totalItems - 1);
            $pct = (float) $item['percentage'];
            $amount = $isLast ? round($remaining, 2) : round($value * ($pct / 100), 2);
            if ($amount <= 0) {
                throw new RuntimeException('Nominal termin hasil perhitungan skema pembayaran harus lebih dari Rp 0.');
            }
            $remaining = round($remaining - $amount, 2);

            $msId = $db->insert('milestones', [
                'contract_id'             => $contractId,
                'sequence'                => (int) $item['sequence'],
                'name'                    => (string) $item['name'],
                'type'                    => (string) $item['type'],
                'percentage'              => $pct,
                'amount'                  => $amount,
                'progress_target_percent' => (float) $item['progress_target_percent'],
                'status'                  => $isFirst ? 'awaiting_payment' : 'locked',
                'due_date'                => $isFirst ? today_str((int) $db->setting('invoice_due_days', 7)) : null,
                'created_at'              => $now,
                'updated_at'              => $now,
            ]);

            if ($isFirst) {
                $firstMilestoneId = $msId;
            }
        }

        // Terbitkan Invoice Termin 1 otomatis
        if ($firstMilestoneId !== null) {
            $this->issueMilestoneInvoice($contractId, $firstMilestoneId);
        }

        return (array) $db->fetch('SELECT * FROM contracts WHERE id = ?', [$contractId]);
    }

    /**
     * Terbitkan Invoice untuk milestone tertentu (idempoten).
     *
     * @return array<string, mixed>
     */
    public function issueMilestoneInvoice(int $contractId, int $milestoneId): array
    {
        $db = db();
        return $db->transaction(function () use ($db, $contractId, $milestoneId): array {
            $ms = $db->fetch('SELECT * FROM milestones WHERE id = ? AND contract_id = ? FOR UPDATE', [$milestoneId, $contractId]);
            if (!$ms) {
                throw new RuntimeException('Termin tidak ditemukan.');
            }

            $existing = $db->fetch(
                "SELECT * FROM invoices WHERE contract_id = ? AND milestone_id = ? AND status NOT IN ('cancelled','void') LIMIT 1",
                [$contractId, $milestoneId]
            );
            if ($existing) {
                return $existing;
            }

            $dueDays = max(1, (int) $db->setting('invoice_due_days', config('mytender.invoice_due_days', 7)));
            $amount = (float) $ms['amount'];
            $now = now_str();
            $invNumber = 'INV/MYT/' . date('Ymd') . '/' . rand_alnum(6);

            $invId = $db->insert('invoices', [
                'invoice_number' => $invNumber,
                'contract_id'    => $contractId,
                'milestone_id'   => $milestoneId,
                'type'           => 'milestone',
                'amount'         => $amount,
                'admin_fee'      => 0.00,
                'total_amount'   => $amount,
                'status'         => 'unpaid',
                'issued_at'      => $now,
                'due_date'       => today_str($dueDays),
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);

            $db->update('milestones', [
                'invoiced_at' => $now,
                'updated_at'  => $now,
            ], 'id = ?', [$milestoneId]);

            return (array) $db->fetch('SELECT * FROM invoices WHERE id = ?', [$invId]);
        });
    }

    /**
     * Terbitkan Invoice untuk Addendum positif.
     *
     * @return array<string, mixed>
     */
    public function issueAddendumInvoice(int $contractId, int $addendumId, float $amount): array
    {
        $db = db();
        $dueDays = max(1, (int) $db->setting('invoice_due_days', 7));
        $now = now_str();
        $invId = $db->insert('invoices', [
            'invoice_number' => 'INV/ADD/' . date('Ymd') . '/' . rand_alnum(6),
            'contract_id'    => $contractId,
            'addendum_id'    => $addendumId,
            'type'           => 'addendum',
            'amount'         => $amount,
            'admin_fee'      => 0.00,
            'total_amount'   => $amount,
            'status'         => 'unpaid',
            'issued_at'      => $now,
            'due_date'       => today_str($dueDays),
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        return (array) $db->fetch('SELECT * FROM invoices WHERE id = ?', [$invId]);
    }

    /**
     * Menyetujui Addendum dua arah (kerja tambah, kerja kurang/negatif, atau perpanjangan waktu).
     */
    public function approveAddendum(int $addendumId, int $responderUserId, ?string $notes = null, ?int $expectedContractId = null): void
    {
        $db = db();
        $notifyData = null;

        $db->transaction(function () use ($db, $addendumId, $responderUserId, $notes, $expectedContractId, &$notifyData): void {
            // Hierarki lock konsisten: contracts -> addenda -> milestones (cegah InnoDB deadlock)
            $addLookup = $db->fetch('SELECT contract_id FROM addenda WHERE id = ? LIMIT 1', [$addendumId]);
            if (!$addLookup) {
                throw new RuntimeException('Addendum tidak ditemukan.');
            }
            $contractId = (int) $addLookup['contract_id'];
            if ($expectedContractId !== null && $contractId !== $expectedContractId) {
                throw new RuntimeException('Addendum tidak sesuai dengan kontrak ini.');
            }

            $contract = $db->fetch(
                'SELECT c.*, cp.user_id AS contractor_user_id FROM contracts c JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id WHERE c.id = ? FOR UPDATE',
                [$contractId]
            );
            if (!$contract) {
                throw new RuntimeException('Kontrak tidak ditemukan.');
            }
            if ($responderUserId !== (int) $contract['client_id'] && $responderUserId !== (int) $contract['contractor_user_id']) {
                throw new RuntimeException('Anda tidak berwenang menyetujui addendum pada kontrak ini.');
            }
            if ((string) $contract['status'] !== 'active') {
                throw new RuntimeException('Addendum hanya dapat disetujui pada kontrak yang berstatus aktif.');
            }

            $addendum = $db->fetch('SELECT * FROM addenda WHERE id = ? AND contract_id = ? FOR UPDATE', [$addendumId, $contractId]);
            if (!$addendum || $addendum['status'] !== 'pending_approval') {
                throw new RuntimeException('Addendum sudah diproses sebelumnya.');
            }
            if ((int) $addendum['requested_by'] === $responderUserId) {
                throw new RuntimeException('Pengaju tidak dapat menyetujui addendumnya sendiri.');
            }

            // Cegah perubahan nilai setelah termin serah terima (handover) disetujui/dicairkan atau retensi terbentuk
            $existingRet = $db->fetch('SELECT id FROM retentions WHERE contract_id = ? LIMIT 1', [$contractId]);
            $settledHandover = $db->fetch(
                "SELECT id FROM milestones WHERE contract_id = ? AND type = 'handover' AND status IN ('approved', 'disbursed') LIMIT 1",
                [$contractId]
            );
            if ($existingRet || $settledHandover) {
                throw new RuntimeException('Addendum tidak dapat disetujui karena termin serah terima sudah disetujui/dicairkan atau retensi sudah terbentuk.');
            }

            $delta = (float) $addendum['value_change'];
            $newValue = round((float) $contract['current_value'] + $delta, 2);
            if ($newValue <= 0) {
                throw new RuntimeException('Nilai kontrak setelah addendum harus lebih dari Rp 0.');
            }

            $durDelta = (int) $addendum['duration_change_days'];
            $newDuration = max(1, min(3650, (int) $contract['current_duration_days'] + $durDelta));
            $baseStart = !empty($contract['start_date']) ? strtotime((string) $contract['start_date']) : false;
            if ($baseStart !== false) {
                $newEndDate = date('Y-m-d', $baseStart + ($newDuration * 86400));
            } elseif (!empty($contract['end_date'])) {
                $appliedDelta = $newDuration - (int) $contract['current_duration_days'];
                $newEndDate = date('Y-m-d', strtotime((string) $contract['end_date'] . ($appliedDelta >= 0 ? " +{$appliedDelta}" : " {$appliedDelta}") . ' days'));
            } else {
                $newEndDate = null;
            }

            $now = now_str();
            $retPct = (float) $contract['retention_percent'];
            $feePct = (float) $contract['platform_fee_percent'];
            $unpaidMilestones = [];
            $plannedDeductions = [];
            $pendingRemoteOrdersToExpire = [];

            if ($delta > 0 && $retPct > 0) {
                // Pastikan termin serah terima (handover) masih sanggup menutup platform fee + kenaikan retensi
                $handoverMs = $db->fetch(
                    "SELECT id, amount, status FROM milestones WHERE contract_id = ? AND type = 'handover' AND status != 'disbursed' ORDER BY sequence DESC LIMIT 1 FOR UPDATE",
                    [$contractId]
                );
                if ($handoverMs) {
                    $hGross = round((float) $handoverMs['amount'], 2);
                    $hFee = round($hGross * ($feePct / 100), 2);
                    $newRetAmount = round($newValue * ($retPct / 100), 2);
                    if (($hGross - $hFee - $newRetAmount) < 0) {
                        throw new RuntimeException(
                            'Addendum tambah ini membuat total retensi (' . rupiah($newRetAmount) . ') + biaya platform (' . rupiah($hFee) . ') melebihi nilai termin serah terima (' . rupiah($hGross) . '). Kurangi nilai addendum atau koordinasikan dengan Admin.'
                        );
                    }
                }
            }

            if ($delta < 0) {
                // Validasi kecukupan termin belum dibayar SEBELUM mengubah nilai kontrak agar invariant saldo terjaga
                $unpaidMilestones = $db->fetchAll(
                    "SELECT * FROM milestones WHERE contract_id = ? AND status IN ('locked', 'awaiting_payment') ORDER BY sequence DESC FOR UPDATE",
                    [$contractId]
                );
                $minHandoverFloor = $retPct > 0
                    ? max(1000.0, ceil(($newValue * ($retPct / 100)) / max(0.01, 1.0 - ($feePct / 100))))
                    : 1000.0;

                $remainingReduction = abs($delta);
                foreach ($unpaidMilestones as $ms) {
                    if ($remainingReduction <= 0.01) {
                        break;
                    }
                    $msAmt = (float) $ms['amount'];
                    $floor = ((string) $ms['type'] === 'handover') ? $minHandoverFloor : 1000.0;
                    $maxDeduct = max(0.0, round($msAmt - $floor, 2));
                    $deduct = min($remainingReduction, $maxDeduct);
                    if ($deduct > 0) {
                        $plannedDeductions[(int) $ms['id']] = round($msAmt - $deduct, 2);
                        $remainingReduction = round($remainingReduction - $deduct, 2);
                    }
                }
                if ($remainingReduction > 0.01) {
                    throw new RuntimeException(
                        'Nilai pengurangan (' . rupiah(abs($delta)) . ') melebihi saldo termin belum dibayar yang dapat dipotong tanpa melanggar batas minimum & retensi. Gunakan mekanisme Sengketa/Mediasi untuk pengembalian dana yang sudah masuk Escrow.'
                    );
                }

                // Cek dan kedaluwarsakan transaksi Midtrans in-flight sebelum menurunkan nominal invoice (fail-closed)
                foreach (array_keys($plannedDeductions) as $msId) {
                    $pendingPms = $db->fetchAll(
                        "SELECT p.id, p.order_id FROM payments p JOIN invoices i ON i.id = p.invoice_id WHERE i.milestone_id = ? AND i.status IN ('unpaid','overdue') AND p.gateway = 'midtrans' AND p.transaction_status = 'pending' AND (p.snap_token IS NULL OR p.snap_token NOT LIKE 'sandbox-%')",
                        [$msId]
                    );
                    foreach ($pendingPms as $ppm) {
                        $pendingRemoteOrdersToExpire[] = (string) $ppm['order_id'];
                    }
                }
                if (!empty($pendingRemoteOrdersToExpire)) {
                    $snapSvc = new MidtransSnapService();
                    foreach ($pendingRemoteOrdersToExpire as $remOrderId) {
                        $expRes = $snapSvc->expireTransaction($remOrderId);
                        if (!empty($expRes['already_settled'])) {
                            throw new RuntimeException(
                                "Addendum kurang dibatalkan karena transaksi Midtrans {$remOrderId} pada termin terkait ternyata sudah dibayar/settlement. Sinkronkan status pembayaran terlebih dahulu."
                            );
                        }
                        if (empty($expRes['expired']) && ($expRes['status'] ?? '') !== 'unconfigured') {
                            throw new RuntimeException(
                                "Gagal membatalkan transaksi Midtrans tertunda ({$remOrderId}) sebelum mengubah nominal tagihan. Coba lagi beberapa saat."
                            );
                        }
                    }
                }
            }

            $db->update('addenda', [
                'status'          => 'approved',
                'value_before'    => $contract['current_value'],
                'value_after'     => $newValue,
                'duration_before' => $contract['current_duration_days'],
                'duration_after'  => $newDuration,
                'responded_by'    => $responderUserId,
                'responded_at'    => $now,
                'response_notes'  => $notes,
                'applied_at'      => $now,
                'updated_at'      => $now,
            ], 'id = ?', [$addendumId]);

            $db->update('contracts', [
                'current_value'         => $newValue,
                'current_duration_days' => $newDuration,
                'end_date'              => $newEndDate,
                'updated_at'            => $now,
            ], 'id = ?', [$contractId]);

            if ($delta > 0) {
                // Kerja tambah -> terbitkan invoice tambahan
                $this->issueAddendumInvoice($contractId, $addendumId, $delta);
            } elseif ($delta < 0) {
                foreach ($plannedDeductions as $msId => $newMsAmt) {
                    $db->update('milestones', [
                        'amount'     => $newMsAmt,
                        'updated_at' => $now,
                    ], 'id = ?', [$msId]);

                    // Sinkronkan invoice unpaid & kedaluwarsakan payment pending lama agar nominal Midtrans tidak selisih
                    $unpaidInvs = $db->fetchAll(
                        "SELECT id FROM invoices WHERE milestone_id = ? AND status IN ('unpaid', 'overdue') FOR UPDATE",
                        [$msId]
                    );
                    foreach ($unpaidInvs as $uInv) {
                        $db->query(
                            'UPDATE invoices SET amount = ?, total_amount = ? + admin_fee, updated_at = ? WHERE id = ?',
                            [$newMsAmt, $newMsAmt, $now, (int) $uInv['id']]
                        );
                        $db->query(
                            "UPDATE payments SET transaction_status = 'expire', updated_at = ? WHERE invoice_id = ? AND transaction_status = 'pending'",
                            [$now, (int) $uInv['id']]
                        );
                    }
                }

                // Hitung ulang persentase SELURUH termin aktif agar SUM(percentage) == 100.00%
                $allActiveMs = $db->fetchAll(
                    "SELECT id, amount FROM milestones WHERE contract_id = ? AND status != 'cancelled' ORDER BY sequence ASC FOR UPDATE",
                    [$contractId]
                );
                $msTotalAmt = 0.0;
                foreach ($allActiveMs as $ams) {
                    $msTotalAmt += (float) $ams['amount'];
                }
                if ($msTotalAmt > 0.0 && !empty($allActiveMs)) {
                    $remPct = 100.00;
                    $cntMs = count($allActiveMs);
                    foreach ($allActiveMs as $i => $ams) {
                        $pctVal = ($i === $cntMs - 1)
                            ? round($remPct, 2)
                            : round(((float) $ams['amount'] / $msTotalAmt) * 100, 2);
                        $remPct = round($remPct - $pctVal, 2);
                        $db->update('milestones', ['percentage' => max(0.0, $pctVal), 'updated_at' => $now], 'id = ?', [(int) $ams['id']]);
                    }
                }
            }

            AuditService::record('addendum.approved', 'App\\Models\\Addendum', $addendumId, [
                'current_value' => $contract['current_value'],
            ], [
                'current_value' => $newValue,
                'value_change'  => $delta,
            ], "Addendum {$addendum['addendum_number']} disetujui.");

            $notifyData = [
                'requester_id'    => (int) $addendum['requested_by'],
                'addendum_number' => (string) $addendum['addendum_number'],
                'contract_number' => (string) $contract['contract_number'],
                'new_value'       => $newValue,
            ];
        });

        if ($notifyData !== null) {
            (new NotificationService())->notifyUserById(
                $notifyData['requester_id'],
                'addendum.approved',
                "Addendum {$notifyData['addendum_number']} Disetujui",
                "Pengajuan addendum {$notifyData['addendum_number']} pada kontrak {$notifyData['contract_number']} telah disetujui. Nilai kontrak aktif kini " . rupiah($notifyData['new_value']) . '.',
                'App\\Models\\Addendum',
                $addendumId
            );
        }
    }

    public static function currentEscrowBalance(int $contractId): float
    {
        $val = db()->fetchValue(
            'SELECT balance_after FROM escrow_transactions WHERE contract_id = ? ORDER BY id DESC LIMIT 1',
            [$contractId],
            0.0
        );
        return (float) $val;
    }
}
