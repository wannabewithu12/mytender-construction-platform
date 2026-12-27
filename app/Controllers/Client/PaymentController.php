<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Services\ContractService;
use Core\Auth;
use Core\Request;

final class PaymentController
{
    public function index(Request $request): string
    {
        $db = db();
        $uid = (int) Auth::id();

        $contracts = $db->fetchAll(
            'SELECT c.*, p.code AS project_code, p.title AS project_title, cp.company_name
             FROM contracts c
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             WHERE c.client_id = ? AND p.deleted_at IS NULL ORDER BY c.id DESC',
            [$uid]
        );

        $escrowBalance = 0.0;
        foreach ($contracts as $c) {
            $escrowBalance += ContractService::currentEscrowBalance((int) $c['id']);
        }

        $invoices = $db->fetchAll(
            "SELECT i.*, c.contract_number, c.status AS contract_status, p.code AS project_code, p.title AS project_title,
                    cp.company_name, m.name AS milestone_name, a.title AS addendum_title
             FROM invoices i
             JOIN contracts c ON c.id = i.contract_id
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             LEFT JOIN milestones m ON m.id = i.milestone_id
             LEFT JOIN addenda a ON a.id = i.addendum_id
             WHERE c.client_id = ? AND p.deleted_at IS NULL
             ORDER BY FIELD(i.status, 'overdue','unpaid','paid','cancelled','void'), i.id DESC",
            [$uid]
        );

        foreach ($invoices as &$inv) {
            $inv['latest_midtrans'] = $db->fetch(
                "SELECT * FROM payments WHERE invoice_id = ? AND gateway = 'midtrans' AND (snap_token IS NULL OR snap_token NOT LIKE 'sandbox-%') ORDER BY id DESC LIMIT 1",
                [(int) $inv['id']]
            );
        }
        unset($inv);

        $escrowTransactions = $db->fetchAll(
            'SELECT et.*, p.title AS project_title, c.contract_number, i.invoice_number
             FROM escrow_transactions et
             JOIN contracts c ON c.id = et.contract_id
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN invoices i ON i.id = et.invoice_id
             WHERE c.client_id = ? AND p.deleted_at IS NULL
             ORDER BY et.id DESC LIMIT 30',
            [$uid]
        );

        // Tender siap pilih pemenang & buat tagihan (hanya setelah sealed-bid deadline berakhir / status evaluation)
        $readyToAwardTenders = $db->fetchAll(
            "SELECT t.*, p.title AS project_title, p.budget_ceiling, r.name AS regency_name
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             WHERE p.client_id = ? AND p.deleted_at IS NULL
               AND (t.status = 'evaluation' OR (t.status = 'published' AND t.bid_deadline <= NOW()))
               AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id)
               AND EXISTS (SELECT 1 FROM bids b WHERE b.tender_id = t.id AND b.status IN ('submitted','shortlisted'))
             ORDER BY t.id DESC",
            [$uid]
        );
        foreach ($readyToAwardTenders as &$rt) {
            $rt['bids'] = $db->fetchAll(
                "SELECT b.*, cp.company_name
                 FROM bids b
                 JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
                 JOIN users u ON u.id = cp.user_id
                 WHERE b.tender_id = ? AND b.status IN ('submitted','shortlisted')
                   AND cp.verification_status = 'verified' AND cp.deleted_at IS NULL
                   AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL
                 ORDER BY b.offered_price ASC",
                [(int) $rt['id']]
            );
        }
        unset($rt);
        $readyToAwardTenders = array_values(array_filter($readyToAwardTenders, static fn (array $t): bool => !empty($t['bids'])));

        // Direct Booking berstatus quoted siap disetujui & dibayar
        $readyToAcceptBookings = $db->fetchAll(
            "SELECT b.*, p.title AS project_title, p.budget_ceiling, cp.company_name, r.name AS regency_name
             FROM bookings b
             JOIN projects p ON p.id = b.project_id
             JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             WHERE p.client_id = ? AND p.deleted_at IS NULL AND b.status = 'quoted'
               AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id)
             ORDER BY b.id DESC",
            [$uid]
        );

        $schemes = $db->fetchAll('SELECT * FROM payment_schemes WHERE is_active = 1 ORDER BY is_default DESC, id ASC');

        $totalPaid = 0.0;
        $totalUnpaid = 0.0;
        $unpaidCount = 0;
        $paidCount = 0;
        foreach ($invoices as $inv) {
            if ($inv['status'] === 'paid') {
                $totalPaid += (float) $inv['total_amount'];
                $paidCount++;
            } elseif (in_array($inv['status'], ['unpaid', 'overdue'], true)) {
                $totalUnpaid += (float) $inv['total_amount'];
                $unpaidCount++;
            }
        }

        $stats = [
            'escrow_balance'     => $escrowBalance,
            'total_paid'         => $totalPaid,
            'total_unpaid'       => $totalUnpaid,
            'unpaid_count'       => $unpaidCount,
            'paid_count'         => $paidCount,
            'ready_action_count' => count($readyToAwardTenders) + count($readyToAcceptBookings),
        ];

        $clientKey = (string) config('midtrans.client_key', '');
        $hasMidtransSnap = $clientKey !== '' && $clientKey !== 'SB-Mid-client-xxxxxxxxxxxxxxxx';

        return view('klien.payments.index', compact(
            'contracts', 'invoices', 'escrowTransactions', 'readyToAwardTenders',
            'readyToAcceptBookings', 'schemes', 'stats', 'hasMidtransSnap'
        ));
    }
}
