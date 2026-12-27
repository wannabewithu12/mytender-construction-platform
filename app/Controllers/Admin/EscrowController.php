<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\EscrowDisbursementService;
use Core\Auth;
use Core\Request;
use RuntimeException;

final class EscrowController
{
    public function index(Request $request): string
    {
        $db = db();

        $approvedMilestones = $db->fetchAll(
            "SELECT m.*, c.contract_number, c.platform_fee_percent, c.retention_percent, c.current_value,
                    p.code AS project_code, p.title AS project_title,
                    cp.company_name, cp.bank_name, cp.bank_account_number, cp.bank_account_holder,
                    (SELECT COUNT(*) FROM disputes d WHERE d.contract_id = c.id AND d.status NOT IN ('resolved','closed')) AS open_disputes
             FROM milestones m
             JOIN contracts c ON c.id = m.contract_id
             JOIN projects p ON p.id = c.project_id
             JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             WHERE m.status = 'approved'
               AND p.deleted_at IS NULL
               AND c.status NOT IN ('terminated', 'suspended')
             ORDER BY m.approved_at ASC, m.id ASC"
        );

        $approvedAddenda = $db->fetchAll(
            "SELECT a.*, c.contract_number, c.platform_fee_percent, p.code AS project_code, p.title AS project_title,
                    cp.company_name, cp.bank_name, cp.bank_account_number, cp.bank_account_holder,
                    i.total_amount AS paid_amount,
                    (SELECT COUNT(*) FROM disputes d WHERE d.contract_id = c.id AND d.status NOT IN ('resolved','closed')) AS open_disputes
             FROM addenda a
             JOIN contracts c ON c.id = a.contract_id
             JOIN projects p ON p.id = c.project_id
             JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             JOIN invoices i ON i.addendum_id = a.id AND i.status = 'paid'
             WHERE a.status = 'approved' AND a.value_change > 0
               AND p.deleted_at IS NULL
               AND c.status NOT IN ('terminated', 'suspended')
               AND NOT EXISTS (SELECT 1 FROM disbursements d WHERE d.addendum_id = a.id AND d.type = 'addendum')
             ORDER BY a.id ASC"
        );

        $heldRetentions = $db->fetchAll(
            "SELECT r.*, c.contract_number, p.code AS project_code, p.title AS project_title,
                    cp.company_name, cp.bank_name, cp.bank_account_number, cp.bank_account_holder,
                    (SELECT COUNT(*) FROM disputes d WHERE d.contract_id = c.id AND d.status NOT IN ('resolved','closed')) AS open_disputes,
                    (SELECT COUNT(*) FROM handovers h WHERE h.contract_id = c.id AND h.type = 'fho' AND h.status = 'signed') AS has_signed_fho
             FROM retentions r
             JOIN contracts c ON c.id = r.contract_id
             JOIN projects p ON p.id = c.project_id
             JOIN contractor_profiles cp ON cp.id = c.contractor_profile_id
             WHERE r.status = 'held'
               AND p.deleted_at IS NULL
               AND c.status NOT IN ('terminated', 'suspended')
             ORDER BY r.release_due_at ASC"
        );

        $ledger = $db->fetchAll(
            'SELECT et.*, c.contract_number, p.title AS project_title
             FROM escrow_transactions et
             JOIN contracts c ON c.id = et.contract_id
             JOIN projects p ON p.id = c.project_id
             ORDER BY et.id DESC LIMIT 40'
        );

        $disbursements = $db->fetchAll(
            'SELECT d.*, c.contract_number, cp.company_name
             FROM disbursements d
             JOIN contracts c ON c.id = d.contract_id
             JOIN contractor_profiles cp ON cp.id = d.contractor_profile_id
             ORDER BY d.id DESC LIMIT 25'
        );

        return view('admin.escrow', compact('approvedMilestones', 'approvedAddenda', 'heldRetentions', 'ledger', 'disbursements'));
    }

    public function disburseMilestone(Request $request, string $milestoneId): never
    {
        $ref = mb_substr(trim((string) $request->input('transfer_reference', '')), 0, 100) ?: null;
        $notes = mb_substr(trim((string) $request->input('notes', '')), 0, 1000) ?: null;
        try {
            $res = (new EscrowDisbursementService())->disburseMilestone((int) $milestoneId, (int) Auth::id(), $ref, $notes);
            redirect(route('admin.escrow.index'), 'success', "Pencairan {$res['disbursement_number']} (" . rupiah($res['net_amount']) . ' bersih) berhasil dicatat!');
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }
    }

    public function disburseAddendum(Request $request, string $addendumId): never
    {
        $ref = mb_substr(trim((string) $request->input('transfer_reference', '')), 0, 100) ?: null;
        try {
            $res = (new EscrowDisbursementService())->disburseAddendum((int) $addendumId, (int) Auth::id(), $ref);
            redirect(route('admin.escrow.index'), 'success', "Pencairan Addendum {$res['disbursement_number']} (" . rupiah($res['net_amount']) . ' bersih) berhasil!');
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }
    }

    public function releaseRetention(Request $request, string $retentionId): never
    {
        $ref = mb_substr(trim((string) $request->input('transfer_reference', '')), 0, 100) ?: null;
        try {
            $res = (new EscrowDisbursementService())->releaseRetention((int) $retentionId, (int) Auth::id(), $ref);
            redirect(route('admin.escrow.index'), 'success', "Dana retensi {$res['disbursement_number']} (" . rupiah($res['amount']) . ') berhasil dilepas dan kontrak selesai!');
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }
    }
}
