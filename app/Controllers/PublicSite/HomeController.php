<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use Core\Request;

final class HomeController
{
    public function index(Request $request): string
    {
        $db = db();

        $stats = [
            'escrow_held' => max(0.0, (float) $db->fetchValue(
                'SELECT COALESCE(SUM(et.balance_after), 0) FROM escrow_transactions et INNER JOIN (SELECT MAX(id) AS max_id FROM escrow_transactions GROUP BY contract_id) latest ON et.id = latest.max_id',
                [],
                0.0
            )),
            'tenders'              => (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.status IN ('published','evaluation','awarded') AND p.deleted_at IS NULL", [], 0),
            'bids'                 => (int) $db->fetchValue("SELECT COUNT(*) FROM bids b JOIN tenders t ON t.id = b.tender_id JOIN projects p ON p.id = t.project_id WHERE b.status != 'withdrawn' AND p.deleted_at IS NULL", [], 0),
            'contracts'            => (int) $db->fetchValue('SELECT COUNT(*) FROM contracts c JOIN projects p ON p.id = c.project_id WHERE p.deleted_at IS NULL', [], 0),
            'vault_docs'           => (int) $db->fetchValue('SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL', [], 0),
            'verified_contractors' => (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL", [], 0),
            'pending_contractors'  => (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'pending' AND cp.deleted_at IS NULL AND u.deleted_at IS NULL", [], 0),
        ];

        $policy = [
            'retention_percent' => (float) $db->setting('retention_percent', config('mytender.retention_percent', 5.0)),
            'retention_days'    => (int) $db->setting('retention_days', config('mytender.retention_days', 30)),
        ];

        $featuredTenders = $db->fetchAll(
            "SELECT t.*, p.title, p.code, p.budget_ceiling, p.expected_duration_days, p.building_type,
                    s.name AS specialization_name, r.name AS regency_name,
                    (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status != 'withdrawn') AS bids_total
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             WHERE t.status IN ('published','evaluation','awarded') AND p.deleted_at IS NULL
             ORDER BY t.id DESC LIMIT 4"
        );

        $featuredContractors = $db->fetchAll(
            "SELECT cp.*, r.name AS regency_name, pr.name AS province_name
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN regencies r ON r.id = cp.regency_id
             LEFT JOIN provinces pr ON pr.id = cp.province_id
             WHERE cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL
             ORDER BY cp.rating_avg DESC, cp.completed_projects_count DESC LIMIT 3"
        );

        return view('welcome', compact('stats', 'policy', 'featuredTenders', 'featuredContractors'));
    }
}
