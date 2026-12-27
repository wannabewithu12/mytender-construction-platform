<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Services\ContractService;
use Core\Auth;
use Core\Request;

final class DashboardController
{
    public function index(Request $request): string
    {
        $db = db();
        $uid = (int) Auth::id();

        $projects = $db->fetchAll(
            "SELECT p.*, s.name AS specialization_name, r.name AS regency_name,
                    t.id AS tender_id, t.tender_number, t.status AS tender_status, t.bid_deadline,
                    (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status != 'withdrawn') AS bids_count,
                    c.id AS contract_id, c.contract_number, c.status AS contract_status, c.overall_progress, c.current_value
             FROM projects p
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             LEFT JOIN tenders t ON t.project_id = p.id
             LEFT JOIN contracts c ON c.project_id = p.id
             WHERE p.client_id = ? AND p.deleted_at IS NULL
             ORDER BY p.id DESC LIMIT 10",
            [$uid]
        );

        $contracts = $db->fetchAll('SELECT c.id, c.current_value FROM contracts c JOIN projects p ON p.id = c.project_id WHERE c.client_id = ? AND p.deleted_at IS NULL', [$uid]);
        $escrowBalance = 0.0;
        foreach ($contracts as $c) {
            $escrowBalance += ContractService::currentEscrowBalance((int) $c['id']);
        }

        $unpaidInvoices = $db->fetchAll(
            "SELECT i.*, p.code AS project_code, p.title AS project_title, c.contract_number, m.name AS milestone_name
             FROM invoices i
             JOIN contracts c ON c.id = i.contract_id
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN milestones m ON m.id = i.milestone_id
             WHERE c.client_id = ? AND p.deleted_at IS NULL AND i.status IN ('unpaid','overdue')
             ORDER BY i.due_date ASC LIMIT 6",
            [$uid]
        );

        $unpaidSummary = $db->fetch(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(i.total_amount), 0) AS total
             FROM invoices i
             JOIN contracts c ON c.id = i.contract_id
             JOIN projects p ON p.id = c.project_id
             WHERE c.client_id = ? AND p.deleted_at IS NULL AND i.status IN ('unpaid','overdue')",
            [$uid]
        );

        $stats = [
            'total_projects'   => (int) $db->fetchValue('SELECT COUNT(*) FROM projects WHERE client_id = ? AND deleted_at IS NULL', [$uid], 0),
            'active_tenders'   => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.client_id = ? AND p.deleted_at IS NULL AND t.status IN ('draft','published','evaluation')", [$uid], 0),
            'active_contracts' => (int) $db->fetchValue("SELECT COUNT(*) FROM contracts c JOIN projects p ON p.id = c.project_id WHERE c.client_id = ? AND p.deleted_at IS NULL AND c.status IN ('pending_signature','active','handover','retention')", [$uid], 0),
            'escrow_balance'   => $escrowBalance,
            'unpaid_count'     => (int) ($unpaidSummary['cnt'] ?? 0),
            'unpaid_total'     => (float) ($unpaidSummary['total'] ?? 0.0),
        ];

        return view('klien.dashboard', compact('projects', 'unpaidInvoices', 'stats'));
    }
}
