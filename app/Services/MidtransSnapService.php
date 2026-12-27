<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Integrasi Midtrans Snap API & Status API v2 menggunakan cURL PHP Native.
 */
final class MidtransSnapService
{
    /**
     * @return array<string, mixed>
     */
    public function createTransaction(int $invoiceId, array $payer): array
    {
        $db = db();
        $invoice = $db->fetch(
            'SELECT i.*, c.status AS contract_status FROM invoices i JOIN contracts c ON c.id = i.contract_id WHERE i.id = ?',
            [$invoiceId]
        );
        if (!$invoice) {
            throw new RuntimeException('Invoice tidak ditemukan.');
        }
        if ($invoice['status'] === 'paid') {
            throw new RuntimeException('Invoice ini sudah dibayar.');
        }
        if (in_array((string) $invoice['status'], ['cancelled', 'void'], true)) {
            throw new RuntimeException('Invoice ini sudah dibatalkan atau tidak berlaku.');
        }
        if ((string) $invoice['contract_status'] === 'pending_signature') {
            throw new RuntimeException('Kontrak SPK harus ditandatangani oleh Klien dan Kontraktor terlebih dahulu sebelum pembayaran ke Escrow dibuka.');
        }
        if (!in_array((string) $invoice['contract_status'], ['active', 'handover', 'retention'], true)) {
            throw new RuntimeException('Kontrak ini tidak dalam status aktif untuk pembayaran.');
        }

        $serverKey = (string) config('midtrans.server_key', '');
        if ($serverKey === '') {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $isProduction = (bool) config('midtrans.is_production', false);
        $expectedHostPrefix = $isProduction ? 'https://app.midtrans.com/' : 'https://app.sandbox.midtrans.com/';

        // Daur ulang Snap token pending (< 15 menit) pada environment yang sama (serialize lewat GET_LOCK per invoice)
        $lockName = 'mytender_snap_inv_' . $invoiceId;
        $gotLock = (int) $db->fetchValue('SELECT GET_LOCK(?, 5)', [$lockName], 0) === 1;
        try {
            $existing = $db->fetch(
                "SELECT * FROM payments WHERE invoice_id = ? AND gateway = 'midtrans' AND transaction_status = 'pending' AND snap_token IS NOT NULL AND snap_token NOT LIKE 'sandbox-%' AND snap_redirect_url LIKE ? AND created_at >= ? ORDER BY id DESC LIMIT 1",
                [$invoiceId, $expectedHostPrefix . '%', now_str(-900)]
            );
            if ($existing && abs((float) $existing['gross_amount'] - (float) $invoice['total_amount']) < 1.0) {
                return [
                    'payment_id'    => (int) $existing['id'],
                    'order_id'      => (string) $existing['order_id'],
                    'snap_token'    => (string) $existing['snap_token'],
                    'redirect_url'  => $existing['snap_redirect_url'],
                    'client_key'    => (string) config('midtrans.client_key', ''),
                    'is_production' => $isProduction,
                    'reused'        => true,
                ];
            }

            $defaultSnapUrl = $isProduction
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
            $snapUrl = trim((string) config('midtrans.snap_url', '')) ?: $defaultSnapUrl;
            $orderId = 'MYT-SNAP-' . date('YmdHis') . '-' . rand_alnum(6);
            $grossAmount = (int) round((float) $invoice['total_amount']);

            $payload = [
                'transaction_details' => [
                    'order_id'     => $orderId,
                    'gross_amount' => $grossAmount,
                ],
                'item_details' => [[
                    'id'       => (string) $invoice['invoice_number'],
                    'price'    => $grossAmount,
                    'quantity' => 1,
                    'name'     => substr("Pembayaran {$invoice['invoice_number']}", 0, 50),
                ]],
                'customer_details' => [
                    'first_name' => (string) ($payer['name'] ?? 'Klien MyTender'),
                    'email'      => (string) ($payer['email'] ?? ''),
                    'phone'      => (string) ($payer['phone'] ?? ''),
                ],
                'credit_card' => [
                    'secure' => (bool) config('midtrans.is_3ds', true),
                ],
            ];

            $resp = $this->curlJson('POST', $snapUrl, $serverKey, $payload);
            if ($resp['status'] < 200 || $resp['status'] >= 300) {
                $err = (string) ($resp['body']['error_messages'][0] ?? 'Gagal membuat transaksi Midtrans Snap (HTTP ' . $resp['status'] . ').');
                throw new RuntimeException($err);
            }

            $snapToken = (string) ($resp['body']['token'] ?? '');
            $redirectUrl = (string) ($resp['body']['redirect_url'] ?? '');
            if ($snapToken === '') {
                throw new RuntimeException('Midtrans Snap tidak mengembalikan token transaksi.');
            }

            $now = now_str();
            $paymentId = $db->insert('payments', [
                'invoice_id'         => $invoiceId,
                'order_id'           => $orderId,
                'gateway'            => 'midtrans',
                'snap_token'         => $snapToken,
                'snap_redirect_url'  => $redirectUrl ?: null,
                'gross_amount'       => $invoice['total_amount'],
                'transaction_status' => 'pending',
                'transaction_time'   => $now,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);

            return [
                'payment_id'    => $paymentId,
                'order_id'      => $orderId,
                'snap_token'    => $snapToken,
                'redirect_url'  => $redirectUrl ?: null,
                'client_key'    => (string) config('midtrans.client_key', ''),
                'is_production' => $isProduction,
                'reused'        => false,
            ];
        } finally {
            if ($gotLock) {
                $db->fetchValue('SELECT RELEASE_LOCK(?)', [$lockName], 0);
            }
        }
    }

    /**
     * Sinkronisasi status transaksi langsung ke Midtrans Status API v2.
     *
     * @return array<string, mixed>
     */
    public function syncStatus(int $invoiceId, ?string $orderId = null, ?int $actorUserId = null): array
    {
        $db = db();
        $invoice = $db->fetch('SELECT * FROM invoices WHERE id = ? LIMIT 1', [$invoiceId]);
        if (!$invoice) {
            throw new RuntimeException('Invoice tidak ditemukan.');
        }

        $payment = $orderId
            ? $db->fetch("SELECT * FROM payments WHERE invoice_id = ? AND order_id = ? AND gateway = 'midtrans' LIMIT 1", [$invoiceId, $orderId])
            : $db->fetch("SELECT * FROM payments WHERE invoice_id = ? AND gateway = 'midtrans' AND (snap_token IS NULL OR snap_token NOT LIKE 'sandbox-%') ORDER BY id DESC LIMIT 1", [$invoiceId]);

        if (!$payment) {
            throw new RuntimeException('Belum ada transaksi Midtrans untuk tagihan ini.');
        }

        $serverKey = (string) config('midtrans.server_key', '');
        if ($serverKey === '') {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }
        $defaultApiUrl = (bool) config('midtrans.is_production', false)
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';
        $apiBase = rtrim(trim((string) config('midtrans.api_url', '')) ?: $defaultApiUrl, '/');
        $resp = $this->curlJson('GET', "{$apiBase}/" . rawurlencode((string) $payment['order_id']) . '/status', $serverKey);

        if ($resp['status'] === 404 || ($resp['body']['status_code'] ?? '') === '404') {
            return ['settled' => false, 'status' => 'pending', 'message' => 'Transaksi belum dibayar di Midtrans. Silakan pilih metode pembayaran pada popup Midtrans.'];
        }
        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            throw new RuntimeException('Gagal mengecek status Midtrans (HTTP ' . $resp['status'] . ').');
        }

        $body = $resp['body'];
        $txStatus = strtolower((string) ($body['transaction_status'] ?? 'pending'));
        $fraud = strtolower((string) ($body['fraud_status'] ?? ''));
        $bank = (string) ($body['va_numbers'][0]['bank'] ?? $body['bank'] ?? '');
        $va = (string) ($body['va_numbers'][0]['va_number'] ?? $body['permata_va_number'] ?? '');

        if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraud === 'accept')) {
            $remoteGross = (float) ($body['gross_amount'] ?? 0);
            if ($remoteGross <= 0 || abs($remoteGross - round((float) $invoice['total_amount'])) > 1.0) {
                throw new RuntimeException('Nominal pembayaran Midtrans tidak sesuai dengan nilai invoice saat ini. Hubungi Admin.');
            }
            (new PaymentSettlementService())->settleInvoice(
                invoiceId: $invoiceId,
                existingPaymentId: (int) $payment['id'],
                paymentData: [
                    'transaction_id'     => $body['transaction_id'] ?? null,
                    'payment_type'       => $body['payment_type'] ?? null,
                    'bank'               => $bank ?: null,
                    'va_number'          => $va ?: null,
                    'transaction_status' => 'settlement',
                    'fraud_status'       => $fraud ?: 'accept',
                    'raw_notification'   => $body,
                ],
                actorUserId: $actorUserId,
                sourceLabel: 'Midtrans Status Sync'
            );
            return ['settled' => true, 'status' => 'settlement', 'message' => 'Pembayaran terkonfirmasi lunas di Midtrans! Dana telah masuk rekening Escrow.'];
        }

        $mapped = in_array($txStatus, ['pending', 'capture', 'deny', 'cancel', 'expire', 'failure', 'refund', 'partial_refund'], true) ? $txStatus : 'pending';
        $isRefund = in_array($mapped, ['refund', 'partial_refund'], true);
        $curStatus = (string) $payment['transaction_status'];
        $wasAlreadyRefund = in_array($curStatus, ['refund', 'partial_refund'], true);
        // Jangan turunkan status pembayaran yang sudah terminal (settlement / refund) akibat status terlambat
        if (!in_array($curStatus, ['settlement', 'refund', 'partial_refund'], true) || $isRefund) {
            $db->update('payments', [
                'transaction_status' => $mapped,
                'fraud_status'       => $fraud ?: $payment['fraud_status'],
                'payment_type'       => $body['payment_type'] ?? $payment['payment_type'],
                'bank'               => $bank ?: $payment['bank'],
                'va_number'          => $va ?: $payment['va_number'],
                'updated_at'         => now_str(),
            ], 'id = ?', [(int) $payment['id']]);
        }

        if ($isRefund && !$wasAlreadyRefund) {
            self::handleRefundHold((int) $invoice['contract_id'], (int) $invoice['id'], (string) $payment['order_id'], $mapped, (string) $invoice['invoice_number']);
        }

        return ['settled' => false, 'status' => $mapped, 'message' => 'Status Midtrans saat ini: ' . strtoupper($mapped) . '.'];
    }

    /**
     * Kedaluwarsakan transaksi pending di sisi Midtrans (/v2/{order_id}/expire) sebelum mengubah nominal invoice.
     *
     * @return array{expired: bool, already_settled: bool, status: string}
     */
    public function expireTransaction(string $orderId): array
    {
        $serverKey = (string) config('midtrans.server_key', '');
        if ($serverKey === '') {
            return ['expired' => false, 'already_settled' => false, 'status' => 'unconfigured'];
        }
        $defaultApiUrl = (bool) config('midtrans.is_production', false)
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';
        $apiBase = rtrim(trim((string) config('midtrans.api_url', '')) ?: $defaultApiUrl, '/');

        // Cek status terlebih dahulu untuk mendeteksi pembayaran yang ternyata sudah settlement
        $statusResp = $this->curlJson('GET', "{$apiBase}/" . rawurlencode($orderId) . '/status', $serverKey);
        if ($statusResp['status'] >= 200 && $statusResp['status'] < 300) {
            $tx = strtolower((string) ($statusResp['body']['transaction_status'] ?? ''));
            $fraud = strtolower((string) ($statusResp['body']['fraud_status'] ?? ''));
            if ($tx === 'settlement' || ($tx === 'capture' && $fraud === 'accept')) {
                return ['expired' => false, 'already_settled' => true, 'status' => $tx];
            }
            if (in_array($tx, ['expire', 'cancel', 'deny'], true)) {
                return ['expired' => true, 'already_settled' => false, 'status' => $tx];
            }
        }

        $expResp = $this->curlJson('POST', "{$apiBase}/" . rawurlencode($orderId) . '/expire', $serverKey, []);
        $expTx = strtolower((string) ($expResp['body']['transaction_status'] ?? ''));
        return [
            'expired'         => ($expResp['status'] >= 200 && $expResp['status'] < 300) || $expResp['status'] === 404,
            'already_settled' => $expTx === 'settlement',
            'status'          => $expTx ?: ('http_' . $expResp['status']),
        ];
    }

    /**
     * Bekukan kontrak dan Escrow secara otomatis ketika Midtrans melaporkan refund / chargeback.
     */
    public static function handleRefundHold(int $contractId, int $invoiceId, string $orderId, string $mappedStatus, string $invoiceNumber): void
    {
        $db = db();
        $now = now_str();
        $createdDisputeId = null;

        try {
            $db->transaction(function () use ($db, $contractId, $orderId, $mappedStatus, $invoiceNumber, $now, &$createdDisputeId): void {
                $contract = $db->fetch('SELECT * FROM contracts WHERE id = ? FOR UPDATE', [$contractId]);
                if (!$contract) {
                    return;
                }
                if (in_array((string) $contract['status'], ['active', 'handover', 'retention', 'pending_signature'], true)) {
                    $db->update('contracts', [
                        'status'     => 'suspended',
                        'updated_at' => $now,
                    ], 'id = ?', [$contractId]);
                }

                $openPaymentDispute = $db->fetch(
                    "SELECT id FROM disputes WHERE contract_id = ? AND category = 'payment' AND status NOT IN ('resolved','closed') LIMIT 1",
                    [$contractId]
                );
                if (!$openPaymentDispute) {
                    $createdDisputeId = $db->insert('disputes', [
                        'ticket_number' => 'DSP/RFND/' . date('Y/m') . '/' . rand_alnum(4),
                        'contract_id'   => $contractId,
                        'raised_by'     => (int) $contract['client_id'],
                        'category'      => 'payment',
                        'priority'      => 'high',
                        'subject'       => "Hold Otomatis Refund Midtrans ({$invoiceNumber})",
                        'description'   => "Midtrans melaporkan status {$mappedStatus} untuk order {$orderId} pada invoice {$invoiceNumber}. Kontrak dan pencairan Escrow dibekukan otomatis untuk rekonsiliasi Admin.",
                        'status'        => 'open',
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ]);
                }

                AuditService::record(
                    'escrow.refund_auto_hold',
                    'App\\Models\\Contract',
                    $contractId,
                    ['status' => $contract['status']],
                    ['status' => 'suspended', 'order_id' => $orderId, 'refund_status' => $mappedStatus],
                    "Kontrak & Escrow dibekukan otomatis akibat {$mappedStatus} Midtrans ({$orderId})."
                );
            });
        } catch (\Throwable $e) {
            log_app('error', "Gagal membekukan kontrak #{$contractId} saat refund {$orderId}: " . $e->getMessage());
        }

        (new NotificationService())->notifyAdmins(
            'payment.refund_alert',
            "URGENT: Escrow Dibekukan — Refund Midtrans {$invoiceNumber}",
            "Midtrans melaporkan {$mappedStatus} untuk order {$orderId} (invoice {$invoiceNumber}). Kontrak telah ditangguhkan otomatis & tiket hold sengketa dibuat. Lakukan rekonsiliasi sebelum membuka kembali pencairan.",
            'App\\Models\\Invoice',
            $invoiceId
        );
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function curlJson(string $method, string $url, string $serverKey, ?array $payload = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi cURL PHP tidak aktif di server ini.');
        }
        $ch = curl_init($url);
        $headers = [
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($serverKey . ':'),
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? []);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Gagal menghubungi server Midtrans: ' . $err);
        }
        $decoded = json_decode((string) $raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : []];
    }
}
