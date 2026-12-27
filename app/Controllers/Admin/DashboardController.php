<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Core\Request;

final class DashboardController
{
    public function index(Request $request): string
    {
        $db = db();

        $stats = [
            'total_users'           => (int) $db->fetchValue('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL', [], 0),
            'clients_count'         => (int) $db->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'client' AND deleted_at IS NULL", [], 0),
            'contractors_count'     => (int) $db->fetchValue("SELECT COUNT(*) FROM users WHERE role = 'contractor' AND deleted_at IS NULL", [], 0),
            'pending_verifications' => (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'pending' AND cp.deleted_at IS NULL AND u.deleted_at IS NULL", [], 0),
            'draft_tenders'         => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.status = 'draft' AND p.deleted_at IS NULL", [], 0),
            'ready_disbursements'   => (int) $db->fetchValue("SELECT COUNT(*) FROM milestones m JOIN contracts c ON c.id = m.contract_id JOIN projects p ON p.id = c.project_id WHERE m.status = 'approved' AND p.deleted_at IS NULL AND c.status NOT IN ('terminated','suspended') AND NOT EXISTS (SELECT 1 FROM disputes d WHERE d.contract_id = m.contract_id AND d.status NOT IN ('resolved','closed'))", [], 0),
            'open_disputes'         => (int) $db->fetchValue("SELECT COUNT(*) FROM disputes WHERE status IN ('open','under_review','awaiting_response')", [], 0),
            'escrow_balance'        => (float) $db->fetchValue(
                'SELECT COALESCE(SUM(et.balance_after), 0) FROM escrow_transactions et INNER JOIN (SELECT MAX(id) AS max_id FROM escrow_transactions GROUP BY contract_id) latest ON et.id = latest.max_id',
                [],
                0.0
            ),
            'total_disbursed'       => (float) $db->fetchValue("SELECT COALESCE(SUM(net_amount), 0) FROM disbursements WHERE status = 'completed'", [], 0.0),
            'total_platform_fee'    => (float) $db->fetchValue("SELECT COALESCE(SUM(platform_fee), 0) FROM disbursements WHERE status = 'completed'", [], 0.0),
        ];

        $pendingContractors = $db->fetchAll(
            "SELECT cp.*, u.name AS owner_name, u.email FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'pending' AND cp.deleted_at IS NULL AND u.deleted_at IS NULL ORDER BY cp.verification_submitted_at IS NULL ASC, cp.verification_submitted_at ASC LIMIT 5"
        );
        $recentAudits = $db->fetchAll(
            'SELECT a.*, u.name AS actor_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'
        );

        return view('admin.dashboard', compact('stats', 'pendingContractors', 'recentAudits'));
    }
}
