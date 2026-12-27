<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Services\ContractService;
use Core\Auth;
use Core\Request;
use Core\Response;
use RuntimeException;

final class BidComparisonController
{
    public function show(Request $request, string $tenderId): string
    {
        $db = db();
        $tender = $db->fetch(
            'SELECT t.*, p.code AS project_code, p.title AS project_title, p.client_id, p.budget_ceiling, p.expected_duration_days,
                    r.name AS regency_name
             FROM tenders t
             JOIN projects p ON p.id = t.project_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             WHERE t.id = ? AND p.deleted_at IS NULL LIMIT 1',
            [(int) $tenderId]
        );
        if (!$tender || (int) $tender['client_id'] !== (int) Auth::id()) {
            abort_http(403, 'Anda tidak berwenang mengakses komparasi tender ini.');
        }

        $isSealed = ((string) $tender['status'] === 'published'
            && !empty($tender['bid_deadline'])
            && strtotime((string) $tender['bid_deadline']) > time());

        $sealedBidsCount = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM bids WHERE tender_id = ? AND status != 'withdrawn'",
            [(int) $tender['id']],
            0
        );

        $bids = [];
        if (!$isSealed) {
            $bids = $db->fetchAll(
                "SELECT b.*, cp.company_name, cp.business_entity, cp.slug AS contractor_slug,
                        cp.rating_avg, cp.rating_count, cp.completed_projects_count, cp.verification_status,
                        u.is_active AS contractor_is_active, u.banned_at AS contractor_banned_at
                 FROM bids b
                 JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
                 JOIN users u ON u.id = cp.user_id
                 WHERE b.tender_id = ? AND b.status != 'withdrawn'
                 ORDER BY b.offered_price ASC, b.created_at ASC",
                [(int) $tender['id']]
            );

            foreach ($bids as &$bid) {
                $bid['rab_doc'] = $db->fetch(
                    "SELECT * FROM documents WHERE documentable_type = 'App\\\\Models\\\\Bid' AND documentable_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1",
                    [(int) $bid['id']]
                );
            }
            unset($bid);
        }

        $schemes = $db->fetchAll('SELECT * FROM payment_schemes WHERE is_active = 1 ORDER BY is_default DESC, id ASC');
        $contract = $db->fetch('SELECT * FROM contracts WHERE project_id = ? LIMIT 1', [(int) $tender['project_id']]);

        return view('klien.tenders.compare', compact('tender', 'bids', 'schemes', 'contract', 'isSealed', 'sealedBidsCount'));
    }

    public function award(Request $request, string $tenderId, string $bidId): never
    {
        $db = db();
        $tender = $db->fetch('SELECT t.*, p.client_id, p.code FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.id = ?', [(int) $tenderId]);
        if (!$tender || (int) $tender['client_id'] !== (int) Auth::id()) {
            abort_http(403, 'Hanya Pemilik Proyek yang dapat menetapkan pemenang tender.');
        }

        $schemeId = $request->input('payment_scheme_id') ? (int) $request->input('payment_scheme_id') : null;
        try {
            $contract = (new ContractService())->awardTender((int) $tenderId, (int) $bidId, $schemeId);
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        $target = $request->input('redirect_to') === 'payments'
            ? route('klien.payments.index')
            : route('projects.room', [$tender['code'], 'tab' => 'pembayaran']);

        redirect($target, 'success', "Pemenang tender ditetapkan! Kontrak {$contract['contract_number']} & Invoice Termin 1 telah terbit — silakan selesaikan pembayaran ke Escrow.");
    }

    public function downloadRab(Request $request, string $docId): never
    {
        $db = db();
        $doc = $db->fetch(
            "SELECT d.*, p.client_id, t.status AS tender_status, t.bid_deadline
             FROM documents d
             JOIN bids b ON b.id = d.documentable_id
             JOIN tenders t ON t.id = b.tender_id
             JOIN projects p ON p.id = d.project_id
             WHERE d.id = ?
               AND d.deleted_at IS NULL
               AND d.documentable_type = 'App\\\\Models\\\\Bid'
               AND d.category = 'rab'
               AND b.status NOT IN ('draft', 'withdrawn')
               AND p.deleted_at IS NULL
             LIMIT 1",
            [(int) $docId]
        );
        if (!$doc || ((int) $doc['client_id'] !== (int) Auth::id() && !Auth::isAdmin())) {
            abort_http(403, 'Tidak berwenang mengunduh dokumen RAB ini.');
        }
        if (
            !Auth::isAdmin()
            && (string) $doc['tender_status'] === 'published'
            && !empty($doc['bid_deadline'])
            && strtotime((string) $doc['bid_deadline']) > time()
        ) {
            abort_http(403, 'Dokumen RAB masih tersegel (sealed bid) hingga batas waktu penawaran berakhir.');
        }
        Response::download(private_file_path((string) $doc['path']), (string) ($doc['original_name'] ?: basename((string) $doc['path'])));
    }
}
