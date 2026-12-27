<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;
use RuntimeException;

final class ProjectController
{
    public function index(Request $request): string
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];
        $db = db();

        $contracts = $db->fetchAll(
            'SELECT c.*, p.code AS project_code, p.title AS project_title, u.name AS client_name
             FROM contracts c JOIN projects p ON p.id = c.project_id JOIN users u ON u.id = c.client_id
             WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL ORDER BY c.id DESC',
            [$cid]
        );

        $bookings = $db->fetchAll(
            'SELECT b.*, p.code AS project_code, p.title AS project_title, p.budget_ceiling, p.address,
                    u.name AS client_name, u.phone AS client_phone,
                    sv.id AS site_visit_id, sv.scheduled_at, sv.status AS survey_status, sv.measured_area_m2,
                    c.contract_number
             FROM bookings b
             JOIN projects p ON p.id = b.project_id
             JOIN users u ON u.id = p.client_id
             LEFT JOIN site_visits sv ON sv.id = (SELECT MAX(sv2.id) FROM site_visits sv2 WHERE sv2.booking_id = b.id)
             LEFT JOIN contracts c ON c.booking_id = b.id
             WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL
             ORDER BY b.id DESC',
            [$cid]
        );

        return view('kontraktor.projects', compact('profile', 'contracts', 'bookings'));
    }

    public function quoteBooking(Request $request, string $bookingId): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile || $profile['verification_status'] !== 'verified') {
            back('error', 'Hanya kontraktor terverifikasi yang dapat mengirim quotation (BR-01).');
        }

        $db = db();
        $bk = $db->fetch('SELECT b.*, p.client_id, p.title FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.id = ? AND b.contractor_profile_id = ? AND p.deleted_at IS NULL', [(int) $bookingId, (int) $profile['id']]);
        if (!$bk || !in_array((string) $bk['status'], ['requested', 'survey_scheduled', 'surveyed', 'quoted'], true)) {
            back('error', 'Booking ini tidak dapat diberi penawaran.');
        }
        if ((string) $bk['status'] !== 'quoted' && !empty($bk['expires_at']) && strtotime((string) $bk['expires_at']) < time()) {
            $nowExp = now_str();
            $db->transaction(function () use ($db, $bookingId, $bk, $nowExp): void {
                $db->update('bookings', ['status' => 'expired', 'updated_at' => $nowExp], 'id = ?', [(int) $bookingId]);
                $db->update('projects', ['status' => 'cancelled', 'cancelled_at' => $nowExp, 'updated_at' => $nowExp], 'id = ?', [(int) $bk['project_id']]);
                $db->query(
                    "UPDATE site_visits SET status = 'cancelled', updated_at = ? WHERE booking_id = ? AND status IN ('proposed', 'confirmed', 'rescheduled')",
                    [$nowExp, (int) $bookingId]
                );
            });
            back('error', 'Batas waktu respons Direct Booking ini sudah kedaluwarsa.');
        }

        $v = new Validator($request->all(), [
            'quoted_price'         => 'required|numeric|min:1000000|max:999999999999',
            'quoted_duration_days' => 'required|integer|min:7|max:1095',
            'quotation_notes'      => 'nullable|string|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $now = now_str();
        try {
            $db->transaction(function () use ($db, $bookingId, $profile, $data, $now): void {
                $locked = $db->fetch(
                    'SELECT b.*, p.deleted_at AS proj_deleted_at FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.id = ? AND b.contractor_profile_id = ? FOR UPDATE',
                    [(int) $bookingId, (int) $profile['id']]
                );
                if (!$locked || $locked['proj_deleted_at'] !== null || !in_array((string) $locked['status'], ['requested', 'survey_scheduled', 'surveyed', 'quoted'], true)) {
                    throw new \RuntimeException('Booking ini sudah diproses atau tidak dapat diberi penawaran.');
                }
                $hasContract = $db->fetch('SELECT id FROM contracts WHERE booking_id = ? OR project_id = ? LIMIT 1', [(int) $bookingId, (int) $locked['project_id']]);
                if ($hasContract) {
                    throw new \RuntimeException('Booking ini sudah terikat kontrak SPK sehingga penawaran tidak dapat diubah.');
                }
                $affected = $db->query(
                    "UPDATE bookings SET quoted_price = ?, quoted_duration_days = ?, quotation_notes = ?, status = 'quoted', quoted_at = ?, responded_at = ?, updated_at = ?
                     WHERE id = ? AND status IN ('requested', 'survey_scheduled', 'surveyed', 'quoted')",
                    [(float) $data['quoted_price'], (int) $data['quoted_duration_days'], $data['quotation_notes'] ?: null, $now, $now, $now, (int) $bookingId]
                )->rowCount();
                if ($affected !== 1) {
                    throw new \RuntimeException('Booking sudah diproses oleh permintaan lain.');
                }
            });
        } catch (\RuntimeException $e) {
            back('error', $e->getMessage());
        }

        (new NotificationService())->notifyUserById(
            (int) $bk['client_id'],
            'booking.quoted',
            'Penawaran Direct Booking Diterima',
            "{$profile['company_name']} mengirim penawaran harga " . rupiah($data['quoted_price']) . " ({$data['quoted_duration_days']} hari) untuk proyek {$bk['title']}.",
            'App\\Models\\Booking',
            (int) $bookingId
        );

        redirect(route('kontraktor.projects.index'), 'success', 'Penawaran harga Direct Booking berhasil dikirim ke klien.');
    }

    public function declineBooking(Request $request, string $bookingId): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $db = db();
        $bk = $db->fetch(
            'SELECT b.*, p.client_id, p.title FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.id = ? AND b.contractor_profile_id = ? AND p.deleted_at IS NULL',
            [(int) $bookingId, (int) $profile['id']]
        );
        if (!$bk) {
            abort_http(404);
        }
        if (!in_array((string) $bk['status'], ['requested', 'survey_scheduled', 'surveyed', 'quoted'], true)) {
            back('error', 'Permintaan Direct Booking ini tidak dapat ditolak karena sudah diproses atau terkontrak.');
        }

        $now = now_str();
        try {
            $db->transaction(function () use ($db, $bookingId, $profile, $bk, $now): void {
                $locked = $db->fetch(
                    'SELECT * FROM bookings WHERE id = ? AND contractor_profile_id = ? FOR UPDATE',
                    [(int) $bookingId, (int) $profile['id']]
                );
                if (!$locked || !in_array((string) $locked['status'], ['requested', 'survey_scheduled', 'surveyed', 'quoted'], true)) {
                    throw new RuntimeException('Permintaan Direct Booking ini tidak dapat ditolak.');
                }
                $hasContract = $db->fetch('SELECT id FROM contracts WHERE booking_id = ? LIMIT 1', [(int) $bookingId]);
                if ($hasContract) {
                    throw new RuntimeException('Direct Booking yang sudah memiliki kontrak SPK tidak dapat ditolak.');
                }

                $db->update('bookings', ['status' => 'declined', 'responded_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $bookingId]);
                $db->update('projects', ['status' => 'cancelled', 'cancelled_at' => $now, 'updated_at' => $now], 'id = ?', [(int) $bk['project_id']]);
                $db->query(
                    "UPDATE site_visits SET status = 'cancelled', updated_at = ? WHERE booking_id = ? AND status IN ('proposed', 'confirmed', 'rescheduled')",
                    [$now, (int) $bookingId]
                );
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        (new NotificationService())->notifyUserById(
            (int) $bk['client_id'],
            'booking.declined',
            'Permintaan Direct Booking Ditolak',
            "{$profile['company_name']} tidak dapat menerima permintaan Direct Booking untuk {$bk['title']}.",
            'App\\Models\\Booking',
            (int) $bookingId
        );

        redirect(route('kontraktor.projects.index'), 'success', 'Permintaan Direct Booking telah ditolak.');
    }

    public function updateSiteVisit(Request $request, string $bookingId): never
    {
        $profile = Auth::contractorProfile();
        if (!$profile || $profile['verification_status'] !== 'verified') {
            back('error', 'Hanya kontraktor terverifikasi yang dapat memperbarui hasil survei lokasi (BR-01).');
        }
        $db = db();
        $bk = $db->fetch(
            'SELECT b.* FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.id = ? AND b.contractor_profile_id = ? AND p.deleted_at IS NULL LIMIT 1',
            [(int) $bookingId, (int) $profile['id']]
        );
        if (!$bk) {
            abort_http(404);
        }
        if (!in_array((string) $bk['status'], ['requested', 'survey_scheduled', 'surveyed'], true)) {
            back('error', 'Hasil survei tidak dapat diperbarui pada booking berstatus ' . $bk['status'] . '.');
        }

        $v = new Validator($request->all(), [
            'measured_area_m2' => 'nullable|numeric|min:1|max:99999999',
            'result_notes'     => 'nullable|string|max:2000',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }
        $data = $v->validated();

        $now = now_str();
        $respHours = max(12, (int) db()->setting('booking_response_hours', config('mytender.booking_response_hours', 72)));
        $newExpiresAt = date('Y-m-d H:i:s', time() + $respHours * 3600);
        try {
            $db->transaction(function () use ($db, $bookingId, $data, $now, $newExpiresAt): void {
                $locked = $db->fetch('SELECT id, status, expires_at FROM bookings WHERE id = ? FOR UPDATE', [(int) $bookingId]);
                if (!$locked || !in_array((string) $locked['status'], ['requested', 'survey_scheduled', 'surveyed'], true)) {
                    throw new RuntimeException('Status booking sudah berubah.');
                }
                $visit = $db->fetch('SELECT id FROM site_visits WHERE booking_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [(int) $bookingId]);
                if ($visit) {
                    $db->update('site_visits', [
                        'status'           => 'completed',
                        'measured_area_m2' => $data['measured_area_m2'] !== null ? (float) $data['measured_area_m2'] : null,
                        'result_notes'     => $data['result_notes'] ?: null,
                        'completed_at'     => $now,
                        'updated_at'       => $now,
                    ], 'id = ?', [(int) $visit['id']]);
                }
                $existingExpTs = !empty($locked['expires_at']) ? strtotime((string) $locked['expires_at']) : 0;
                $targetExp = strtotime($newExpiresAt) > $existingExpTs ? $newExpiresAt : (string) $locked['expires_at'];
                $upd = ['expires_at' => $targetExp, 'updated_at' => $now];
                if (in_array((string) $locked['status'], ['requested', 'survey_scheduled'], true)) {
                    $upd['status'] = 'surveyed';
                }
                $db->update('bookings', $upd, 'id = ?', [(int) $bookingId]);
            });
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        redirect(route('kontraktor.projects.index'), 'success', 'Hasil survei lokasi berhasil dicatat.');
    }
}
