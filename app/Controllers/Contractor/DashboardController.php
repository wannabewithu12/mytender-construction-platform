<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use Core\Auth;
use Core\Request;

final class DashboardController
{
    public function index(Request $request): string
    {
        $db = db();
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403, 'Profil kontraktor tidak ditemukan.');
        }
        $cid = (int) $profile['id'];

        $contracts = $db->fetchAll(
            'SELECT c.*, p.code AS project_code, p.title AS project_title, u.name AS client_name
             FROM contracts c JOIN projects p ON p.id = c.project_id JOIN users u ON u.id = c.client_id
             WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL ORDER BY c.id DESC LIMIT 8',
            [$cid]
        );

        $recentBids = $db->fetchAll(
            'SELECT b.*, t.tender_number, t.id AS tender_id, p.title AS project_title
             FROM bids b JOIN tenders t ON t.id = b.tender_id JOIN projects p ON p.id = t.project_id
             WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL ORDER BY b.id DESC LIMIT 6',
            [$cid]
        );

        $stats = [
            'active_bids'       => (int) $db->fetchValue("SELECT COUNT(*) FROM bids b JOIN tenders t ON t.id = b.tender_id JOIN projects p ON p.id = t.project_id WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL AND b.status IN ('submitted','shortlisted')", [$cid], 0),
            'incoming_bookings' => (int) $db->fetchValue("SELECT COUNT(*) FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL AND b.status IN ('requested','survey_scheduled','surveyed')", [$cid], 0),
            'active_contracts'  => (int) $db->fetchValue("SELECT COUNT(*) FROM contracts c JOIN projects p ON p.id = c.project_id WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL AND c.status IN ('pending_signature','active','handover','retention')", [$cid], 0),
            'total_received'    => (float) $db->fetchValue("SELECT COALESCE(SUM(d.net_amount), 0) FROM disbursements d JOIN contracts c ON c.id = d.contract_id JOIN projects p ON p.id = c.project_id WHERE d.contractor_profile_id = ? AND p.deleted_at IS NULL AND d.status = 'completed'", [$cid], 0.0),
            'retention_held'    => (float) $db->fetchValue("SELECT COALESCE(SUM(r.amount), 0) FROM retentions r JOIN contracts c ON c.id = r.contract_id JOIN projects p ON p.id = c.project_id WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL AND r.status = 'held'", [$cid], 0.0),
        ];

        return view('kontraktor.dashboard', compact('profile', 'contracts', 'recentBids', 'stats'));
    }
}
