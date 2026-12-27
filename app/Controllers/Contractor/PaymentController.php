<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use Core\Auth;
use Core\Request;

final class PaymentController
{
    public function index(Request $request): string
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];
        $db = db();

        $disbursements = $db->fetchAll(
            'SELECT d.*, c.contract_number, p.code AS project_code, p.title AS project_title, m.name AS milestone_name
             FROM disbursements d
             JOIN contracts c ON c.id = d.contract_id
             JOIN projects p ON p.id = c.project_id
             LEFT JOIN milestones m ON m.id = d.milestone_id
             WHERE d.contractor_profile_id = ? AND p.deleted_at IS NULL
             ORDER BY d.id DESC',
            [$cid]
        );

        $retentions = $db->fetchAll(
            'SELECT r.*, c.contract_number, p.code AS project_code, p.title AS project_title
             FROM retentions r
             JOIN contracts c ON c.id = r.contract_id
             JOIN projects p ON p.id = c.project_id
             WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL
             ORDER BY r.id DESC',
            [$cid]
        );

        $completedDisb = array_filter($disbursements, static fn (array $r): bool => (string) ($r['status'] ?? '') === 'completed');
        $stats = [
            'total_gross'     => array_sum(array_map(static fn (array $r): float => (float) $r['gross_amount'], $completedDisb)),
            'total_fee'       => array_sum(array_map(static fn (array $r): float => (float) $r['platform_fee'], $completedDisb)),
            'total_net'       => array_sum(array_map(static fn (array $r): float => (float) $r['net_amount'], $completedDisb)),
            'retention_held'  => array_sum(array_map(static fn (array $r): float => $r['status'] === 'held' ? (float) $r['amount'] : 0.0, $retentions)),
        ];

        return view('kontraktor.payments', compact('profile', 'disbursements', 'retentions', 'stats'));
    }
}
