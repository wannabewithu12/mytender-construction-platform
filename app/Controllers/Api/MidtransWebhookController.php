<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\MidtransSnapService;
use App\Services\NotificationService;
use App\Services\PaymentSettlementService;
use Core\RateLimiter;
use Core\Request;

/**
 * Receiver Webhook Midtrans Server-to-Server dengan verifikasi SHA-512 (timing-safe),
 * anti-flood DB, batas ukuran body aktual, pencegahan downgrade settlement, dan auto-hold refund.
 */
final class MidtransWebhookController
{
    public function handle(Request $request): never
    {
        $rawLen = strlen($request->rawBody());
        $contentLen = (int) $request->header('Content-Length', '0');
        if ($rawLen > 65536 || $contentLen > 65536) {
            json_response(['success' => false, 'message' => 'Payload webhook terlalu besar.'], 413);
        }

        $data = $request->json();
        if (empty($data) && $request->rawBody() !== '') {
            $rawDecoded = json_decode($request->rawBody(), true);
            if (is_array($rawDecoded)) {
                $data = $rawDecoded;
            }
        }
        if (empty($data)) {
            $data = $request->all();
        }
        $orderId = is_scalar($data['order_id'] ?? null) ? trim((string) $data['order_id']) : '';
        $statusCode = is_scalar($data['status_code'] ?? null) ? trim((string) $data['status_code']) : '';
        $grossAmount = is_scalar($data['gross_amount'] ?? null) ? trim((string) $data['gross_amount']) : '';
        $txStatus = is_scalar($data['transaction_status'] ?? null) ? strtolower(trim((string) $data['transaction_status'])) : '';
        $sigKey = is_scalar($data['signature_key'] ?? null) ? strtolower(trim((string) $data['signature_key'])) : '';

        if ($orderId === '' || $statusCode === '' || $grossAmount === '' || $txStatus === '' || $sigKey === '') {
            json_response(['success' => false, 'message' => 'Payload webhook Midtrans tidak lengkap.'], 422);
        }

        $serverKey = (string) config('midtrans.server_key', '');
        if ($serverKey === '') {
            json_response(['success' => false, 'message' => 'MIDTRANS_SERVER_KEY belum dikonfigurasi.'], 503);
        }

        $expectedSig = strtolower(hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey));
        $isValid = hash_equals($expectedSig, $sigKey);

        if (!$isValid) {
            // Batasi flood signature tidak valid agar tidak memenuhi payment_webhook_logs
            $badBucket = RateLimiter::bucketKey('midtrans_bad_sig', $request->ip());
            if (!RateLimiter::allow($badBucket, 30, 60)) {
                json_response(['success' => false, 'message' => 'Terlalu banyak permintaan tidak valid.'], 429);
            }
        }

        $db = db();
        $now = now_str();
        $encodedPayload = $isValid
            ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
            : json_encode(['order_id' => substr($orderId, 0, 100), 'status_code' => substr($statusCode, 0, 5), 'rejected' => 'invalid_signature']);
        $logId = $db->insert('payment_webhook_logs', [
            'order_id'           => substr($orderId, 0, 100),
            'transaction_status' => substr($txStatus, 0, 30),
            'status_code'        => substr($statusCode, 0, 5),
            'gross_amount'       => substr($grossAmount, 0, 30),
            'signature_key'      => substr($sigKey, 0, 255),
            'is_signature_valid' => $isValid ? 1 : 0,
            'payload'            => $encodedPayload,
            'ip_address'         => substr($request->ip(), 0, 45),
            'processing_result'  => $isValid ? null : 'invalid_signature',
            'processed_at'       => $now,
            'created_at'         => $now,
        ]);

        if (!$isValid) {
            json_response(['success' => false, 'message' => 'Signature Midtrans tidak valid.'], 403);
        }

        // Tangani test notification dari Midtrans Dashboard agar mengembalikan 200 OK
        if (str_starts_with($orderId, 'payment_notif_test_')) {
            $db->update('payment_webhook_logs', ['processing_result' => 'ignored_duplicate'], 'id = ?', [$logId]);
            json_response(['success' => true, 'message' => 'Test notification Midtrans diterima.']);
        }

        $payment = $db->fetch("SELECT * FROM payments WHERE order_id = ? AND gateway = 'midtrans' LIMIT 1", [$orderId]);
        if (!$payment) {
            $db->update('payment_webhook_logs', ['processing_result' => 'not_found'], 'id = ?', [$logId]);
            json_response(['success' => false, 'message' => 'Transaksi pembayaran tidak ditemukan.'], 404);
        }

        $invoice = $db->fetch('SELECT * FROM invoices WHERE id = ? LIMIT 1', [(int) $payment['invoice_id']]);
        if (!$invoice) {
            $db->update('payment_webhook_logs', ['processing_result' => 'not_found'], 'id = ?', [$logId]);
            json_response(['success' => false, 'message' => 'Invoice tidak ditemukan.'], 404);
        }

        $receivedGross = (float) $grossAmount;
        $expectedPaymentGross = round((float) $payment['gross_amount']);
        $expectedInvoiceGross = round((float) $invoice['total_amount']);

        if (abs($receivedGross - $expectedPaymentGross) > 1.0 && abs($receivedGross - $expectedInvoiceGross) > 1.0) {
            $msg = "gross_amount_mismatch: payment={$payment['gross_amount']}, invoice={$invoice['total_amount']}, received={$grossAmount}";
            $db->update('payment_webhook_logs', ['processing_result' => 'error', 'error_message' => $msg], 'id = ?', [$logId]);
            (new NotificationService())->notifyAdmins('webhook.amount_mismatch', "Anomali Nominal Webhook — {$invoice['invoice_number']}", $msg, 'App\\Models\\Invoice', (int) $invoice['id']);
            json_response(['success' => false, 'message' => 'Nominal gross_amount tidak sesuai tagihan.'], 422);
        }

        // Jika nominal cocok dengan order Midtrans lama namun invoice sudah diubah (mis. addendum negatif), beri peringatan rekonsiliasi Admin
        if (abs($receivedGross - $expectedInvoiceGross) > 1.0) {
            $deltaMsg = "Nominal webhook Midtrans ({$grossAmount}) cocok dengan order {$orderId} namun berbeda dengan nominal invoice terbaru ({$invoice['total_amount']}). Perlu rekonsiliasi selisih oleh Admin.";
            (new NotificationService())->notifyAdmins('webhook.reconciliation_needed', "Rekonsiliasi Selisih Pembayaran — {$invoice['invoice_number']}", $deltaMsg, 'App\\Models\\Invoice', (int) $invoice['id']);
        }

        $fraud = strtolower(trim((string) ($data['fraud_status'] ?? '')));
        $bank = (string) ($data['va_numbers'][0]['bank'] ?? $data['bank'] ?? '');
        $va = (string) ($data['va_numbers'][0]['va_number'] ?? $data['permata_va_number'] ?? '');

        if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraud === 'accept')) {
            try {
                $res = (new PaymentSettlementService())->settleInvoice(
                    invoiceId: (int) $invoice['id'],
                    existingPaymentId: (int) $payment['id'],
                    paymentData: [
                        'transaction_id'     => $data['transaction_id'] ?? null,
                        'payment_type'       => $data['payment_type'] ?? null,
                        'bank'               => $bank ?: null,
                        'va_number'          => $va ?: null,
                        'paid_amount'        => $receivedGross > 0 ? $receivedGross : null,
                        'transaction_status' => 'settlement',
                        'fraud_status'       => $fraud ?: 'accept',
                        'raw_notification'   => $data,
                    ],
                    actorUserId: null,
                    sourceLabel: 'Midtrans Webhook'
                );
                $db->update('payment_webhook_logs', [
                    'processing_result' => !empty($res['duplicate']) ? 'ignored_duplicate' : 'processed',
                ], 'id = ?', [$logId]);
                json_response(['success' => true, 'message' => 'Webhook settlement diproses.']);
            } catch (\RuntimeException $e) {
                // Jika kontrak non-aktif/suspended namun Midtrans benar-benar sudah settlement, catat status payment agar bukti dana tidak hilang lalu kembalikan 200 agar Midtrans tidak mengulang tanpa henti
                $contractRow = $db->fetch('SELECT status, contract_number FROM contracts WHERE id = ? LIMIT 1', [(int) $invoice['contract_id']]);
                if ($contractRow && in_array((string) $contractRow['status'], ['suspended', 'terminated', 'completed'], true)) {
                    $db->query(
                        "UPDATE payments SET transaction_status = 'settlement', payment_type = COALESCE(?, payment_type), bank = COALESCE(?, bank), va_number = COALESCE(?, va_number), settlement_time = COALESCE(settlement_time, ?), raw_notification = ?, updated_at = ? WHERE id = ? AND transaction_status NOT IN ('refund', 'partial_refund')",
                        [$data['payment_type'] ?? null, $bank ?: null, $va ?: null, $now, $encodedPayload, $now, (int) $payment['id']]
                    );
                    $db->update('payment_webhook_logs', [
                        'processing_result' => 'error',
                        'error_message'     => mb_substr($e->getMessage(), 0, 500),
                    ], 'id = ?', [$logId]);
                    json_response(['success' => true, 'message' => 'Settlement dicatat untuk rekonsiliasi manual Admin.']);
                }
                $db->update('payment_webhook_logs', [
                    'processing_result' => 'error',
                    'error_message'     => mb_substr($e->getMessage(), 0, 500),
                ], 'id = ?', [$logId]);
                json_response(['success' => false, 'message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                log_app('error', '[MidtransWebhook] Internal error order=' . $orderId . ': ' . $e->getMessage());
                $db->update('payment_webhook_logs', [
                    'processing_result' => 'error',
                    'error_message'     => mb_substr($e->getMessage(), 0, 500),
                ], 'id = ?', [$logId]);
                json_response(['success' => false, 'message' => 'Terjadi gangguan sementara pada server saat memproses webhook.'], 500);
            }
        }

        $mapped = in_array($txStatus, ['pending', 'capture', 'deny', 'cancel', 'expire', 'failure', 'refund', 'partial_refund'], true) ? $txStatus : 'pending';
        $isRefund = in_array($mapped, ['refund', 'partial_refund'], true);

        // Atomik guard: cegah webhook terlambat (pending/expire/cancel) menimpa status terminal settlement/refund
        if ($isRefund) {
            $wasAlreadyRefund = in_array((string) $payment['transaction_status'], ['refund', 'partial_refund'], true);
            $db->update('payments', [
                'transaction_status' => $mapped,
                'fraud_status'       => $fraud ?: $payment['fraud_status'],
                'payment_type'       => $data['payment_type'] ?? $payment['payment_type'],
                'bank'               => $bank ?: $payment['bank'],
                'va_number'          => $va ?: $payment['va_number'],
                'raw_notification'   => $encodedPayload,
                'updated_at'         => $now,
            ], 'id = ?', [(int) $payment['id']]);
            $db->update('payment_webhook_logs', [
                'processing_result' => $wasAlreadyRefund ? 'ignored_duplicate' : 'processed',
            ], 'id = ?', [$logId]);

            if (!$wasAlreadyRefund) {
                MidtransSnapService::handleRefundHold(
                    (int) $invoice['contract_id'],
                    (int) $invoice['id'],
                    $orderId,
                    $mapped,
                    (string) $invoice['invoice_number']
                );
            }
        } else {
            $affected = $db->query(
                "UPDATE payments SET transaction_status = ?, fraud_status = ?, payment_type = COALESCE(?, payment_type), bank = COALESCE(?, bank), va_number = COALESCE(?, va_number), raw_notification = ?, updated_at = ?
                 WHERE id = ? AND transaction_status NOT IN ('settlement', 'refund', 'partial_refund')",
                [
                    $mapped,
                    $fraud ?: $payment['fraud_status'],
                    $data['payment_type'] ?? null,
                    $bank ?: null,
                    $va ?: null,
                    $encodedPayload,
                    $now,
                    (int) $payment['id'],
                ]
            )->rowCount();

            $db->update('payment_webhook_logs', [
                'processing_result' => $affected > 0 ? 'processed' : 'ignored_duplicate',
            ], 'id = ?', [$logId]);

            if ($txStatus === 'capture' && $fraud === 'challenge') {
                (new NotificationService())->notifyAdmins(
                    'payment.fraud_challenge',
                    "Fraud Challenge Midtrans — {$invoice['invoice_number']}",
                    "Order {$orderId} masuk status capture/challenge pada Midtrans. Perlu tinjauan sebelum diterima.",
                    'App\\Models\\Invoice',
                    (int) $invoice['id']
                );
            }
        }

        json_response(['success' => true, 'message' => 'Status webhook dicatat (' . $mapped . ').']);
    }
}
