<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Penyelesaian pembayaran invoice secara atomik dan idempoten (ALG-09 & ALG-10).
 * Mengunci baris kontrak (FOR UPDATE) agar rantai balance_after pada escrow_transactions selalu konsisten.
 */
final class PaymentSettlementService
{
    /**
     * @param array<string, mixed> $paymentData
     * @return array<string, mixed>
     */
    public function settleInvoice(
        int $invoiceId,
        ?int $existingPaymentId,
        array $paymentData,
        ?int $actorUserId = null,
        string $sourceLabel = 'Midtrans'
    ): array {
        $db = db();
        $postNotifications = [];

        try {
            $result = $db->transaction(function () use ($db, $invoiceId, $existingPaymentId, $paymentData, $actorUserId, $sourceLabel, &$postNotifications): array {
            // Hierarki lock konsisten: contracts -> invoices -> milestones
            $invLookup = $db->fetch('SELECT contract_id FROM invoices WHERE id = ? LIMIT 1', [$invoiceId]);
            if (!$invLookup) {
                throw new RuntimeException('Invoice tidak ditemukan.');
            }
            $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [(int) $invLookup['contract_id']]);
            if (!$contract) {
                throw new RuntimeException('Kontrak tidak ditemukan.');
            }
            $invoice = $db->fetch('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            if (!$invoice) {
                throw new RuntimeException('Invoice tidak ditemukan.');
            }

            $now = now_str();
            $rawJson = isset($paymentData['raw_notification'])
                ? (is_string($paymentData['raw_notification']) ? $paymentData['raw_notification'] : json_encode($paymentData['raw_notification'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))
                : null;

            // Idempotensi: jika invoice sudah paid, jangan kredit escrow dua kali
            if ($invoice['status'] === 'paid') {
                if ($existingPaymentId) {
                    $curPay = $db->fetch('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$existingPaymentId]);
                    if ($curPay && (string) $curPay['transaction_status'] !== 'settlement') {
                        // Deteksi potensi pembayaran ganda oleh klien dari order_id berbeda
                        $otherSettled = $db->fetch(
                            "SELECT id, order_id FROM payments WHERE invoice_id = ? AND id != ? AND transaction_status = 'settlement' LIMIT 1",
                            [$invoiceId, $existingPaymentId]
                        );
                        $db->update('payments', [
                            'transaction_status' => 'settlement',
                            'payment_type'       => $paymentData['payment_type'] ?? $curPay['payment_type'],
                            'bank'               => $paymentData['bank'] ?? $curPay['bank'],
                            'va_number'          => $paymentData['va_number'] ?? $curPay['va_number'],
                            'settlement_time'    => $now,
                            'raw_notification'   => $rawJson ?: $curPay['raw_notification'],
                            'updated_at'         => $now,
                        ], 'id = ?', [$existingPaymentId]);
                        if ($otherSettled) {
                            $postNotifications[] = [
                                'admins' => true,
                                'event'  => 'payment.double_settlement',
                                'title'  => "Peringatan Pembayaran Ganda — {$invoice['invoice_number']}",
                                'body'   => "Order {$curPay['order_id']} masuk status settlement padahal invoice {$invoice['invoice_number']} sudah dilunasi oleh order {$otherSettled['order_id']}. Perlu verifikasi refund manual.",
                                'type'   => 'App\\Models\\Invoice',
                                'id'     => $invoiceId,
                            ];
                        }
                    }
                }
                return ['settled' => false, 'duplicate' => true, 'invoice' => $invoice];
            }

            if (in_array((string) $invoice['status'], ['cancelled', 'void'], true)) {
                throw new RuntimeException('Invoice sudah dibatalkan.');
            }

            if ((string) $contract['status'] === 'pending_signature') {
                throw new RuntimeException('Kontrak SPK harus ditandatangani oleh kedua pihak sebelum pembayaran dapat diterima ke Escrow.');
            }

            if (in_array((string) $contract['status'], ['terminated', 'completed', 'suspended'], true)) {
                $postNotifications[] = [
                    'admins' => true,
                    'event'  => 'payment.inactive_contract',
                    'title'  => "Pembayaran Masuk pada Kontrak Non-Aktif — {$invoice['invoice_number']}",
                    'body'   => "Terdapat upaya settlement pada kontrak {$contract['contract_number']} yang berstatus {$contract['status']} ({$sourceLabel}). Perlu pemeriksaan manual.",
                    'type'   => 'App\\Models\\Invoice',
                    'id'     => $invoiceId,
                ];
                throw new RuntimeException('Kontrak tidak aktif (' . $contract['status'] . '); pembayaran tidak dapat dikreditkan otomatis.');
            }

            // Cek bentrok unique transaction_id sebelum update/insert
            $txId = isset($paymentData['transaction_id']) && $paymentData['transaction_id'] !== ''
                ? (string) $paymentData['transaction_id']
                : null;
            if ($txId !== null) {
                $dupTx = $existingPaymentId
                    ? $db->fetch('SELECT id FROM payments WHERE transaction_id = ? AND id != ? LIMIT 1', [$txId, $existingPaymentId])
                    : $db->fetch('SELECT id FROM payments WHERE transaction_id = ? LIMIT 1', [$txId]);
                if ($dupTx) {
                    $txId = null;
                }
            }

            // Simpan atau perbarui record payments
            $paymentId = $existingPaymentId;
            if ($paymentId) {
                $db->update('payments', [
                    'transaction_id'     => $txId,
                    'payment_type'       => $paymentData['payment_type'] ?? 'bank_transfer',
                    'bank'               => $paymentData['bank'] ?? null,
                    'va_number'          => $paymentData['va_number'] ?? null,
                    'transaction_status' => 'settlement',
                    'fraud_status'       => $paymentData['fraud_status'] ?? 'accept',
                    'settlement_time'    => $now,
                    'raw_notification'   => $rawJson,
                    'updated_at'         => $now,
                ], 'id = ?', [$paymentId]);
            } else {
                $paymentId = $db->insert('payments', [
                    'invoice_id'         => $invoiceId,
                    'order_id'           => $paymentData['order_id'] ?? ('MYT-PAY-' . date('YmdHis') . '-' . rand_alnum(6)),
                    'gateway'            => 'midtrans',
                    'snap_token'         => $paymentData['snap_token'] ?? ('sandbox-' . bin2hex(random_bytes(10))),
                    'payment_type'       => $paymentData['payment_type'] ?? 'bank_transfer',
                    'bank'               => $paymentData['bank'] ?? 'bca',
                    'va_number'          => $paymentData['va_number'] ?? null,
                    'gross_amount'       => $invoice['total_amount'],
                    'transaction_id'     => $txId ?? uuid_v4(),
                    'transaction_status' => 'settlement',
                    'fraud_status'       => $paymentData['fraud_status'] ?? 'accept',
                    'transaction_time'   => $now,
                    'settlement_time'    => $now,
                    'raw_notification'   => $rawJson,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);
            }

            // Tandai invoice lunas
            $db->update('invoices', [
                'status'     => 'paid',
                'paid_at'    => $now,
                'updated_at' => $now,
            ], 'id = ?', [$invoiceId]);

            // Ubah status milestone terkait menjadi funded hanya jika masih awaiting_payment/locked
            if (!empty($invoice['milestone_id'])) {
                $db->query(
                    "UPDATE milestones SET status = 'funded', funded_at = ?, updated_at = ? WHERE id = ? AND status IN ('awaiting_payment', 'locked')",
                    [$now, $now, (int) $invoice['milestone_id']]
                );
            }

            // ALG-09: Catat kredit deposit pada buku besar escrow menggunakan nominal aktual diterima (mencegah hilangnya selisih overpayment pasca addendum negatif)
            $invoiceAmt = round((float) $invoice['total_amount'], 2);
            $paidAmt = isset($paymentData['paid_amount']) && is_numeric($paymentData['paid_amount']) && (float) $paymentData['paid_amount'] > 0
                ? round((float) $paymentData['paid_amount'], 2)
                : $invoiceAmt;
            $amount = $paidAmt;
            $prevBalance = ContractService::currentEscrowBalance((int) $contract['id']);
            $newBalance = round($prevBalance + $amount, 2);

            $deltaNote = abs($paidAmt - $invoiceAmt) > 1.0
                ? ' [Selisih vs invoice ' . rupiah($invoiceAmt) . ' — perlu rekonsiliasi]'
                : '';

            $db->insert('escrow_transactions', [
                'transaction_code' => 'ESC-' . date('Ymd') . '-' . rand_alnum(8),
                'contract_id'      => (int) $contract['id'],
                'milestone_id'     => $invoice['milestone_id'] ?: null,
                'invoice_id'       => $invoiceId,
                'payment_id'       => $paymentId,
                'type'             => 'deposit',
                'direction'        => 'credit',
                'amount'           => $amount,
                'balance_after'    => $newBalance,
                'description'      => mb_substr("Pembayaran {$invoice['invoice_number']} masuk Escrow ({$sourceLabel}){$deltaNote}", 0, 255),
                'created_by'       => $actorUserId,
                'created_at'       => $now,
            ]);

            AuditService::record('invoice.paid', 'App\\Models\\Invoice', $invoiceId, ['status' => $invoice['status']], [
                'status'        => 'paid',
                'balance_after' => $newBalance,
                'source'        => $sourceLabel,
            ], "Pembayaran {$invoice['invoice_number']} masuk Escrow.", $actorUserId, $actorUserId === null ? 'system' : null);

            $postNotifications[] = [
                'user_id' => (int) $contract['client_id'],
                'event'   => 'invoice.paid',
                'title'   => 'Pembayaran Masuk Escrow',
                'body'    => "Pembayaran {$invoice['invoice_number']} sebesar " . rupiah($amount) . ' telah diterima dan ditahan aman di Escrow MyTender.',
                'type'    => 'App\\Models\\Invoice',
                'id'      => $invoiceId,
            ];
            $cp = $db->fetch('SELECT user_id FROM contractor_profiles WHERE id = ?', [(int) $contract['contractor_profile_id']]);
            if ($cp) {
                $postNotifications[] = [
                    'user_id' => (int) $cp['user_id'],
                    'event'   => 'invoice.paid',
                    'title'   => 'Dana Termin Masuk Escrow',
                    'body'    => "Klien telah melunasi {$invoice['invoice_number']} (" . rupiah($amount) . ") untuk kontrak {$contract['contract_number']}.",
                    'type'    => 'App\\Models\\Contract',
                    'id'      => (int) $contract['id'],
                ];
            }

                return ['settled' => true, 'duplicate' => false, 'balance_after' => $newBalance];
            });
        } finally {
            // Kirim notifikasi setelah transaksi selesai/commit agar tidak menahan lock DB
            if (!empty($postNotifications)) {
                $notifier = new NotificationService();
                foreach ($postNotifications as $n) {
                    if (!empty($n['admins'])) {
                        $notifier->notifyAdmins($n['event'], $n['title'], $n['body'], $n['type'], $n['id']);
                    } else {
                        $notifier->notifyUserById($n['user_id'], $n['event'], $n['title'], $n['body'], $n['type'], $n['id']);
                    }
                }
            }
        }

        return $result;
    }
}
