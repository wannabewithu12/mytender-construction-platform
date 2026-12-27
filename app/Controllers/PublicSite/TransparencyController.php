<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use Core\Request;

final class TransparencyController
{
    public function index(Request $request): string
    {
        $db = db();
        $policy = [
            'platform_fee_percent'   => (float) $db->setting('platform_fee_percent', config('mytender.platform_fee_percent', 2.5)),
            'retention_percent'      => (float) $db->setting('retention_percent', config('mytender.retention_percent', 5.0)),
            'retention_days'         => (int) $db->setting('retention_days', config('mytender.retention_days', 30)),
            'invoice_due_days'       => (int) $db->setting('invoice_due_days', config('mytender.invoice_due_days', 7)),
            'reminder_days_before'   => (int) $db->setting('reminder_days_before', config('mytender.reminder_days_before', 3)),
            'booking_response_hours' => (int) $db->setting('booking_response_hours', config('mytender.booking_response_hours', 72)),
        ];

        $schemes = $db->fetchAll('SELECT * FROM payment_schemes WHERE is_active = 1 ORDER BY is_default DESC, id ASC');
        foreach ($schemes as &$sc) {
            $sc['items'] = $db->fetchAll('SELECT * FROM payment_scheme_items WHERE payment_scheme_id = ? ORDER BY sequence ASC', [(int) $sc['id']]);
        }
        unset($sc);

        $metrics = [
            'escrow_held'          => max(0.0, (float) $db->fetchValue(
                'SELECT COALESCE(SUM(et.balance_after), 0) FROM escrow_transactions et INNER JOIN (SELECT MAX(id) AS max_id FROM escrow_transactions GROUP BY contract_id) latest ON et.id = latest.max_id',
                [],
                0.0
            )),
            'total_disbursed'      => (float) $db->fetchValue("SELECT COALESCE(SUM(net_amount), 0) FROM disbursements WHERE status = 'completed'", [], 0.0),
            'verified_contractors' => (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL", [], 0),
            'disputes_resolved'    => (int) $db->fetchValue("SELECT COUNT(*) FROM disputes WHERE status IN ('resolved','closed')", [], 0),
        ];

        $simItems = $schemes[0]['items'] ?? [
            ['name' => 'Termin 1 - Uang Muka (DP)', 'percentage' => 30],
            ['name' => 'Termin 2 - Progres Fisik 50%', 'percentage' => 40],
            ['name' => 'Termin 3 - Serah Terima 100%', 'percentage' => 30],
        ];

        return view('public.transparency', compact('policy', 'schemes', 'metrics', 'simItems'));
    }
}
