<?php

declare(strict_types=1);

namespace App\Controllers;

use Core\Auth;
use Core\Request;

final class NotificationCenterController
{
    public function feed(Request $request): never
    {
        $user = (array) Auth::user();
        $uid = (int) $user['id'];
        $db = db();

        // 1. Notifikasi in-app tersimpan
        $stored = $db->fetchAll(
            "SELECT * FROM notifications WHERE notifiable_type = 'App\\\\Models\\\\User' AND notifiable_id = ? ORDER BY created_at DESC LIMIT 12",
            [$uid]
        );
        $storedUnread = (int) $db->fetchValue(
            "SELECT COUNT(*) FROM notifications WHERE notifiable_type = 'App\\\\Models\\\\User' AND notifiable_id = ? AND read_at IS NULL",
            [$uid],
            0
        );
        $storedItems = [];
        foreach ($stored as $row) {
            $data = json_decode((string) $row['data'], true) ?: [];
            $isUnread = $row['read_at'] === null;
            $storedItems[] = [
                'id'       => (string) $row['id'],
                'source'   => 'stored',
                'title'    => (string) ($data['title'] ?? 'Notifikasi MyTender'),
                'message'  => (string) ($data['message'] ?? ''),
                'url'      => (string) ($data['url'] ?? route('dashboard')),
                'tone'     => (string) ($data['tone'] ?? 'blue'),
                'unread'   => $isUnread,
                'time_ago' => time_ago($row['created_at'] ?? null),
            ];
        }

        // 2. Aktivitas aktual real-time per role
        $liveItems = $this->buildLiveItems($user);
        $merged = array_slice(array_merge($liveItems, $storedItems), 0, 15);

        json_response([
            'unread_count'  => $storedUnread + count($liveItems),
            'stored_unread' => $storedUnread,
            'live_count'    => count($liveItems),
            'items'         => $merged,
        ]);
    }

    public function markRead(Request $request, string $id): never
    {
        $now = now_str();
        db()->query(
            "UPDATE notifications SET read_at = ?, updated_at = ? WHERE id = ? AND notifiable_type = 'App\\\\Models\\\\User' AND notifiable_id = ? AND read_at IS NULL",
            [$now, $now, $id, (int) Auth::id()]
        );
        json_response(['ok' => true]);
    }

    public function markAllRead(Request $request): never
    {
        $now = now_str();
        db()->query(
            "UPDATE notifications SET read_at = ?, updated_at = ? WHERE notifiable_type = 'App\\\\Models\\\\User' AND notifiable_id = ? AND read_at IS NULL",
            [$now, $now, (int) Auth::id()]
        );
        json_response(['ok' => true]);
    }

    /** @return array<int, array<string, mixed>> */
    private function buildLiveItems(array $user): array
    {
        $db = db();
        $uid = (int) $user['id'];
        $role = (string) $user['role'];
        $items = [];

        if ($role === 'client') {
            $unpaid = $db->fetchAll(
                "SELECT i.*, p.title AS project_title
                 FROM invoices i JOIN contracts c ON c.id = i.contract_id JOIN projects p ON p.id = c.project_id
                 WHERE c.client_id = ? AND p.deleted_at IS NULL AND i.status IN ('unpaid','overdue')
                 ORDER BY i.id DESC LIMIT 4",
                [$uid]
            );
            foreach ($unpaid as $inv) {
                $isOverdue = $inv['status'] === 'overdue';
                $items[] = [
                    'id'       => 'live-inv-' . $inv['id'],
                    'source'   => 'live',
                    'title'    => $isOverdue ? 'Tagihan Melewati Jatuh Tempo' : 'Tagihan Menunggu Pembayaran',
                    'message'  => "{$inv['invoice_number']} ({$inv['project_title']}) — " . rupiah($inv['total_amount']),
                    'url'      => route('klien.payments.index'),
                    'tone'     => $isOverdue ? 'rose' : 'amber',
                    'unread'   => true,
                    'time_ago' => time_ago($inv['created_at'] ?? null),
                ];
            }

            $readyTenders = $db->fetchAll(
                "SELECT t.id, t.tender_number, t.updated_at, p.title,
                        (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status IN ('submitted','shortlisted')) AS cnt
                 FROM tenders t JOIN projects p ON p.id = t.project_id
                 WHERE p.client_id = ? AND p.deleted_at IS NULL
                   AND (t.status = 'evaluation' OR (t.status = 'published' AND t.bid_deadline <= NOW()))
                   AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id)
                   AND EXISTS (SELECT 1 FROM bids b WHERE b.tender_id = t.id AND b.status IN ('submitted','shortlisted'))
                 ORDER BY t.id DESC LIMIT 3",
                [$uid]
            );
            foreach ($readyTenders as $t) {
                $items[] = [
                    'id'       => 'live-t-' . $t['id'],
                    'source'   => 'live',
                    'title'    => 'Penawaran Kontraktor Masuk',
                    'message'  => "{$t['title']} memiliki {$t['cnt']} penawaran siap dipilih.",
                    'url'      => route('klien.tenders.compare', $t['id']),
                    'tone'     => 'emerald',
                    'unread'   => true,
                    'time_ago' => time_ago($t['updated_at'] ?? null),
                ];
            }

            $quotedBookings = $db->fetchAll(
                "SELECT b.id, b.updated_at, p.title, cp.company_name
                 FROM bookings b JOIN projects p ON p.id = b.project_id JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
                 WHERE p.client_id = ? AND p.deleted_at IS NULL AND b.status = 'quoted' AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id)
                 ORDER BY b.id DESC LIMIT 3",
                [$uid]
            );
            foreach ($quotedBookings as $bk) {
                $items[] = [
                    'id'       => 'live-bk-' . $bk['id'],
                    'source'   => 'live',
                    'title'    => 'Penawaran Direct Booking Diterima',
                    'message'  => "{$bk['company_name']} mengirim penawaran untuk {$bk['title']}.",
                    'url'      => route('klien.bookings.index'),
                    'tone'     => 'emerald',
                    'unread'   => true,
                    'time_ago' => time_ago($bk['updated_at'] ?? null),
                ];
            }
        } elseif ($role === 'contractor') {
            $cp = Auth::contractorProfile();
            if ($cp) {
                $cid = (int) $cp['id'];
                $bookings = $db->fetchAll(
                    "SELECT b.id, b.booking_number, b.updated_at, p.title
                     FROM bookings b JOIN projects p ON p.id = b.project_id
                     WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL AND b.status IN ('requested','survey_scheduled','surveyed')
                     ORDER BY b.id DESC LIMIT 4",
                    [$cid]
                );
                foreach ($bookings as $bk) {
                    $items[] = [
                        'id'       => 'live-cbk-' . $bk['id'],
                        'source'   => 'live',
                        'title'    => 'Permintaan Direct Booking',
                        'message'  => "{$bk['title']} menunggu respons atau penawaran Anda.",
                        'url'      => route('kontraktor.projects.index'),
                        'tone'     => 'amber',
                        'unread'   => true,
                        'time_ago' => time_ago($bk['updated_at'] ?? null),
                    ];
                }

                $pendingContracts = $db->fetchAll(
                    "SELECT c.id, c.contract_number, c.created_at, p.code, p.title
                     FROM contracts c JOIN projects p ON p.id = c.project_id
                     WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL AND c.status = 'pending_signature'
                     ORDER BY c.id DESC LIMIT 3",
                    [$cid]
                );
                foreach ($pendingContracts as $c) {
                    $items[] = [
                        'id'       => 'live-cc-' . $c['id'],
                        'source'   => 'live',
                        'title'    => 'Kontrak SPK Baru Terbit',
                        'message'  => "{$c['contract_number']} — {$c['title']}",
                        'url'      => route('projects.room', $c['code']),
                        'tone'     => 'emerald',
                        'unread'   => true,
                        'time_ago' => time_ago($c['created_at'] ?? null),
                    ];
                }
            }
        } elseif ($role === 'admin') {
            $verif = (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'pending' AND cp.deleted_at IS NULL AND u.deleted_at IS NULL", [], 0);
            if ($verif > 0) {
                $items[] = [
                    'id' => 'live-a-verif', 'source' => 'live', 'title' => 'Verifikasi Kontraktor Menunggu',
                    'message' => "{$verif} pengajuan legalitas kontraktor perlu ditinjau.",
                    'url' => route('admin.verification.index'), 'tone' => 'amber', 'unread' => true, 'time_ago' => 'Aktual',
                ];
            }
            $drafts = (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.status = 'draft' AND p.deleted_at IS NULL", [], 0);
            if ($drafts > 0) {
                $items[] = [
                    'id' => 'live-a-tender', 'source' => 'live', 'title' => 'Moderasi Tender Baru',
                    'message' => "{$drafts} tender proyek menunggu persetujuan publikasi.",
                    'url' => route('admin.tenders.index'), 'tone' => 'blue', 'unread' => true, 'time_ago' => 'Aktual',
                ];
            }
            $readyDisb = (int) $db->fetchValue("SELECT COUNT(*) FROM milestones m JOIN contracts c ON c.id = m.contract_id JOIN projects p ON p.id = c.project_id WHERE m.status = 'approved' AND p.deleted_at IS NULL AND c.status NOT IN ('terminated','suspended')", [], 0);
            if ($readyDisb > 0) {
                $items[] = [
                    'id' => 'live-a-escrow', 'source' => 'live', 'title' => 'Antrean Pencairan Escrow',
                    'message' => "{$readyDisb} termin siap dicairkan ke rekening kontraktor.",
                    'url' => route('admin.escrow.index'), 'tone' => 'emerald', 'unread' => true, 'time_ago' => 'Aktual',
                ];
            }
            $disputes = (int) $db->fetchValue("SELECT COUNT(*) FROM disputes d JOIN contracts c ON c.id = d.contract_id JOIN projects p ON p.id = c.project_id WHERE p.deleted_at IS NULL AND d.status IN ('open','under_review','awaiting_response')", [], 0);
            if ($disputes > 0) {
                $items[] = [
                    'id' => 'live-a-dispute', 'source' => 'live', 'title' => 'Tiket Sengketa Aktif',
                    'message' => "{$disputes} sengketa proyek memerlukan mediasi Admin.",
                    'url' => route('admin.disputes.index'), 'tone' => 'rose', 'unread' => true, 'time_ago' => 'Aktual',
                ];
            }
        }

        return $items;
    }
}
