<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Services\ContractService;
use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;
use RuntimeException;

final class BookingController
{
    public function index(Request $request): string
    {
        $db = db();
        $uid = (int) Auth::id();

        $bookings = $db->fetchAll(
            "SELECT b.*, p.code AS project_code, p.title AS project_title, p.budget_ceiling,
                    cp.company_name, cp.slug AS contractor_slug,
                    c.contract_number,
                    sv.scheduled_at AS survey_date, sv.status AS survey_status
             FROM bookings b
             JOIN projects p ON p.id = b.project_id
             JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id
             LEFT JOIN contracts c ON c.booking_id = b.id
             LEFT JOIN site_visits sv ON sv.id = (SELECT MAX(sv2.id) FROM site_visits sv2 WHERE sv2.booking_id = b.id)
             WHERE p.client_id = ? AND p.deleted_at IS NULL
             ORDER BY b.id DESC",
            [$uid]
        );

        $contractors = $db->fetchAll(
            "SELECT cp.id, cp.company_name, cp.business_entity, cp.rating_avg
             FROM contractor_profiles cp
             JOIN users u ON u.id = cp.user_id
             WHERE cp.verification_status = 'verified' AND cp.deleted_at IS NULL
               AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL
             ORDER BY cp.rating_avg DESC, cp.company_name ASC"
        );
        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');
        $regencies = $db->fetchAll('SELECT id, province_id, name FROM regencies ORDER BY name ASC');
        $schemes = $db->fetchAll('SELECT * FROM payment_schemes WHERE is_active = 1 ORDER BY is_default DESC, id ASC');
        $selectedContractor = (int) $request->query('contractor', 0);

        return view('klien.bookings.index', compact(
            'bookings', 'contractors', 'specializations', 'provinces', 'regencies', 'schemes', 'selectedContractor'
        ));
    }

    public function store(Request $request): never
    {
        if (empty(Auth::user()['email_verified_at'])) {
            back('error', 'Verifikasi alamat email Anda terlebih dahulu sebelum membuat permintaan Direct Booking.');
        }

        $v = new Validator($request->all(), [
            'contractor_profile_id' => 'required|integer|exists:contractor_profiles,id',
            'specialization_id'     => 'required|integer|exists:specializations,id',
            'title'                 => 'required|string|min:5|max:180',
            'budget_ceiling'        => 'required|numeric|min:1000000|max:999999999999',
            'province_id'           => 'required|string|exists:provinces,id',
            'regency_id'            => 'required|string|exists:regencies,id',
            'address'               => 'required|string|max:500',
            'client_message'        => 'required|string|min:10|max:1500',
            'survey_date'           => 'required|date|after:now',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        $db = db();
        $regCheck = $db->fetch('SELECT id FROM regencies WHERE id = ? AND province_id = ? LIMIT 1', [$data['regency_id'], $data['province_id']]);
        if (!$regCheck) {
            Session::flashErrors(['regency_id' => 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.']);
            Session::flashInput($request->all());
            back('error', 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.');
        }

        $cp = $db->fetch(
            "SELECT cp.* FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.id = ? AND cp.verification_status = 'verified' AND cp.deleted_at IS NULL AND u.is_active = 1 AND u.banned_at IS NULL AND u.deleted_at IS NULL LIMIT 1",
            [(int) $data['contractor_profile_id']]
        );
        if (!$cp) {
            back('error', 'Kontraktor tidak aktif atau belum terverifikasi (BR-01).');
        }

        $uid = (int) Auth::id();
        $now = now_str();
        $code = (new ContractService())->generateProjectCode();
        $respHours = max(12, (int) $db->setting('booking_response_hours', 72));
        $surveyTs = strtotime((string) $data['survey_date']) ?: (time() + 86400);
        $expiresTs = max(time() + ($respHours * 3600), $surveyTs + ($respHours * 3600));
        $locationNotes = trim($request->string('location_notes', '')) ?: $data['address'];

        $bookingId = $db->transaction(function () use ($db, $data, $uid, $now, $code, $surveyTs, $expiresTs, $locationNotes): int {
            $projectId = $db->insert('projects', [
                'code'                   => $code,
                'client_id'              => $uid,
                'specialization_id'      => (int) $data['specialization_id'],
                'procurement_method'     => 'direct_booking',
                'title'                  => $data['title'],
                'slug'                   => slugify($data['title']) . '-' . strtolower(rand_alnum(4)),
                'description'            => $data['client_message'],
                'building_type'          => 'rumah_tinggal',
                'work_type'              => 'renovation',
                'floors'                 => 1,
                'material_class'         => 'medium',
                'budget_ceiling'         => (float) $data['budget_ceiling'],
                'expected_duration_days' => 60,
                'province_id'            => $data['province_id'],
                'regency_id'             => $data['regency_id'],
                'address'                => $data['address'],
                'status'                 => 'procurement',
                'created_at'             => $now,
                'updated_at'             => $now,
            ]);

            $bid = $db->insert('bookings', [
                'booking_number'        => 'BKG-' . date('Y') . '-' . rand_alnum(6),
                'project_id'            => $projectId,
                'contractor_profile_id' => (int) $data['contractor_profile_id'],
                'status'                => 'survey_scheduled',
                'client_message'        => $data['client_message'],
                'expires_at'            => date('Y-m-d H:i:s', $expiresTs),
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            $db->insert('site_visits', [
                'booking_id'       => $bid,
                'proposed_by'      => $uid,
                'scheduled_at'     => date('Y-m-d H:i:s', $surveyTs),
                'duration_minutes' => 60,
                'location_notes'   => $locationNotes,
                'status'           => 'proposed',
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);

            return $bid;
        });

        (new NotificationService())->notifyUserById(
            (int) $cp['user_id'],
            'booking.requested',
            'Permintaan Direct Booking Baru',
            "Anda menerima permintaan Direct Booking untuk proyek {$data['title']} dengan estimasi " . rupiah($data['budget_ceiling']) . '.',
            'App\\Models\\Booking',
            $bookingId
        );

        redirect(route('klien.bookings.index'), 'success', 'Permintaan Direct Booking & jadwal survei berhasil dikirim ke kontraktor.');
    }

    public function accept(Request $request, string $bookingId): never
    {
        $db = db();
        $bk = $db->fetch('SELECT b.*, p.client_id, p.code FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.id = ?', [(int) $bookingId]);
        if (!$bk || (int) $bk['client_id'] !== (int) Auth::id()) {
            abort_http(403);
        }

        $schemeId = $request->input('payment_scheme_id') ? (int) $request->input('payment_scheme_id') : null;
        $rawExpectedPrice = $request->input('expected_quoted_price');
        $expectedPrice = ($rawExpectedPrice !== null && $rawExpectedPrice !== '' && is_numeric($rawExpectedPrice))
            ? (float) $rawExpectedPrice
            : null;
        $expectedQuotedAt = $request->string('expected_quoted_at', '') ?: null;
        try {
            $contract = (new ContractService())->acceptBooking((int) $bookingId, $schemeId, $expectedPrice, $expectedQuotedAt);
        } catch (RuntimeException $e) {
            back('error', $e->getMessage());
        }

        $target = $request->input('redirect_to') === 'payments'
            ? route('klien.payments.index')
            : route('projects.room', [$bk['code'], 'tab' => 'pembayaran']);

        redirect($target, 'success', "Direct Booking disetujui! Kontrak {$contract['contract_number']} & Invoice Termin 1 telah terbit.");
    }

    public function cancel(Request $request, string $bookingId): never
    {
        $db = db();
        $bk = $db->fetch(
            'SELECT b.*, p.client_id, p.title, cp.user_id AS contractor_user_id FROM bookings b JOIN projects p ON p.id = b.project_id JOIN contractor_profiles cp ON cp.id = b.contractor_profile_id WHERE b.id = ? AND p.deleted_at IS NULL',
            [(int) $bookingId]
        );
        if (!$bk || (int) $bk['client_id'] !== (int) Auth::id()) {
            abort_http(403);
        }
        if (in_array((string) $bk['status'], ['accepted', 'cancelled', 'declined', 'expired'], true)) {
            back('error', 'Booking ini tidak dapat dibatalkan.');
        }

        $now = now_str();
        try {
            $db->transaction(function () use ($db, $bookingId, $bk, $now): void {
                $locked = $db->fetch('SELECT id, status, project_id FROM bookings WHERE id = ? FOR UPDATE', [(int) $bookingId]);
                if (!$locked || in_array((string) $locked['status'], ['accepted', 'cancelled', 'declined', 'expired'], true)) {
                    throw new RuntimeException('Booking ini sudah diproses dan tidak dapat dibatalkan.');
                }
                $hasContract = $db->fetch('SELECT id FROM contracts WHERE booking_id = ? OR project_id = ? LIMIT 1', [(int) $bookingId, (int) $locked['project_id']]);
                if ($hasContract) {
                    throw new RuntimeException('Booking ini sudah terikat kontrak SPK sehingga tidak dapat dibatalkan.');
                }
                $affected = $db->query(
                    "UPDATE bookings SET status = 'cancelled', updated_at = ? WHERE id = ? AND status NOT IN ('accepted', 'cancelled', 'declined', 'expired')",
                    [$now, (int) $bookingId]
                )->rowCount();
                if ($affected !== 1) {
                    throw new RuntimeException('Booking sudah diproses oleh permintaan lain.');
                }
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
            (int) $bk['contractor_user_id'],
            'booking.cancelled',
            'Direct Booking Dibatalkan Klien',
            "Klien membatalkan permintaan Direct Booking {$bk['booking_number']} ({$bk['title']}).",
            'App\\Models\\Booking',
            (int) $bookingId
        );

        redirect(route('klien.bookings.index'), 'success', 'Direct Booking berhasil dibatalkan.');
    }
}
