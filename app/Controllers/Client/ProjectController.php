<?php

declare(strict_types=1);

namespace App\Controllers\Client;

use App\Services\AuditService;
use App\Services\ContractService;
use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;

final class ProjectController
{
    public function index(Request $request): string
    {
        $db = db();
        $uid = (int) Auth::id();
        $projects = $db->fetchAll(
            "SELECT p.*, s.name AS specialization_name, r.name AS regency_name,
                    t.id AS tender_id, t.tender_number, t.status AS tender_status, t.bid_deadline,
                    (SELECT COUNT(*) FROM bids b WHERE b.tender_id = t.id AND b.status != 'withdrawn') AS bids_count,
                    c.id AS contract_id, c.contract_number, c.status AS contract_status, c.overall_progress, c.current_value,
                    bk.id AS booking_id, bk.booking_number, bk.status AS booking_status
             FROM projects p
             LEFT JOIN specializations s ON s.id = p.specialization_id
             LEFT JOIN regencies r ON r.id = p.regency_id
             LEFT JOIN tenders t ON t.project_id = p.id
             LEFT JOIN contracts c ON c.project_id = p.id
             LEFT JOIN bookings bk ON bk.project_id = p.id
             WHERE p.client_id = ? AND p.deleted_at IS NULL
             ORDER BY p.id DESC",
            [$uid]
        );

        return view('klien.projects.index', compact('projects'));
    }

    public function create(Request $request): string
    {
        $db = db();
        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');
        $regencies = $db->fetchAll('SELECT id, province_id, name FROM regencies ORDER BY name ASC');
        $prefill = [
            'budget'            => $request->query('budget', ''),
            'area'              => $request->query('area', ''),
            'floors'            => $request->query('floors', 1),
            'material'          => $request->query('material', 'medium'),
            'specialization_id' => $request->query('specialization_id', ''),
            'province_id'       => $request->query('province_id', ''),
        ];

        return view('klien.projects.create', compact('specializations', 'provinces', 'regencies', 'prefill'));
    }

    public function store(Request $request): never
    {
        if (empty(Auth::user()['email_verified_at'])) {
            back('error', 'Verifikasi alamat email Anda terlebih dahulu sebelum membuat tender proyek baru.');
        }

        $v = new Validator($request->all(), [
            'title'                  => 'required|string|min:5|max:180',
            'specialization_id'      => 'required|integer|exists:specializations,id',
            'building_type'          => 'required|in:rumah_tinggal,ruko,gedung_kantor,gudang,fasilitas_umum,infrastruktur,interior,lainnya',
            'work_type'              => 'required|in:new_build,renovation,extension,repair',
            'land_area_m2'           => 'nullable|numeric|min:1|max:99999999',
            'building_area_m2'       => 'nullable|numeric|min:1|max:99999999',
            'floors'                 => 'required|integer|min:1|max:30',
            'material_class'         => 'required|in:standard,medium,luxury',
            'budget_ceiling'         => 'required|numeric|min:1000000|max:999999999999',
            'expected_start_date'    => 'nullable|date',
            'expected_duration_days' => 'required|integer|min:7|max:1095',
            'province_id'            => 'required|string|exists:provinces,id',
            'regency_id'             => 'required|string|exists:regencies,id',
            'address'                => 'required|string|max:500',
            'latitude'               => 'nullable|numeric|between:-90,90',
            'longitude'              => 'nullable|numeric|between:-180,180',
            'description'            => 'required|string|min:20|max:5000',
            'requirements'           => 'nullable|string|max:2000',
            'bid_deadline'           => 'required|date|after:today',
        ]);

        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $fileErr = Validator::validateFile($request->file('floor_plan'), ['pdf', 'jpg', 'jpeg', 'png'], 5120, false);
        if ($fileErr !== null) {
            Session::flashErrors(['floor_plan' => $fileErr]);
            Session::flashInput($request->all());
            back('error', $fileErr);
        }

        $data = $v->validated();
        $db = db();
        // Pastikan regency sesuai province
        $regCheck = $db->fetch('SELECT id FROM regencies WHERE id = ? AND province_id = ? LIMIT 1', [$data['regency_id'], $data['province_id']]);
        if (!$regCheck) {
            Session::flashErrors(['regency_id' => 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.']);
            Session::flashInput($request->all());
            back('error', 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.');
        }

        $now = now_str();
        $uid = (int) Auth::id();
        $code = (new ContractService())->generateProjectCode();

        $storedFloorPlan = null;
        if ($request->hasFile('floor_plan')) {
            try {
                $storedFloorPlan = store_uploaded_file((array) $request->file('floor_plan'), "vault/{$code}", false);
            } catch (\Throwable $e) {
                Session::flashInput($request->all());
                back('error', $e instanceof \RuntimeException ? $e->getMessage() : 'Gagal memproses berkas lampiran proyek.');
            }
        }

        try {
            $tenderId = $db->transaction(function () use ($db, $data, $now, $uid, $code, $storedFloorPlan): int {
                $projectId = $db->insert('projects', [
                    'code'                   => $code,
                    'client_id'              => $uid,
                    'specialization_id'      => (int) $data['specialization_id'],
                    'procurement_method'     => 'open_tender',
                    'title'                  => $data['title'],
                    'slug'                   => slugify($data['title']) . '-' . strtolower(rand_alnum(6)),
                    'description'            => $data['description'],
                    'building_type'          => $data['building_type'],
                    'work_type'              => $data['work_type'],
                    'land_area_m2'           => $data['land_area_m2'] ?: null,
                    'building_area_m2'       => $data['building_area_m2'] ?: null,
                    'floors'                 => (int) $data['floors'],
                    'material_class'         => $data['material_class'],
                    'budget_ceiling'         => (float) $data['budget_ceiling'],
                    'expected_start_date'    => !empty($data['expected_start_date']) ? (Validator::parseStrictDate((string) $data['expected_start_date'])?->format('Y-m-d')) : null,
                    'expected_duration_days' => (int) $data['expected_duration_days'],
                    'province_id'            => $data['province_id'],
                    'regency_id'             => $data['regency_id'],
                    'address'                => $data['address'],
                    'latitude'               => $data['latitude'] !== null && $data['latitude'] !== '' ? (float) $data['latitude'] : null,
                    'longitude'              => $data['longitude'] !== null && $data['longitude'] !== '' ? (float) $data['longitude'] : null,
                    'status'                 => 'draft',
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);

                $deadlineDt = Validator::parseStrictDate((string) $data['bid_deadline']);
                $deadlineDateOnly = $deadlineDt ? $deadlineDt->format('Y-m-d') : date('Y-m-d', strtotime('+7 days'));
                $deadlineTs = strtotime($deadlineDateOnly . ' 23:59:59') ?: (time() + (7 * 86400));
                $aanwijzingTs = max(time() + 3600, $deadlineTs - (2 * 86400));
                $aanwijzingTs = min($aanwijzingTs, $deadlineTs);
                $tid = $db->insert('tenders', [
                    'tender_number'       => 'TND/MYT/' . date('Y/m') . '/' . rand_alnum(6),
                    'project_id'          => $projectId,
                    'status'              => 'draft',
                    'requirements'        => $data['requirements'] ?: null,
                    'published_at'        => null,
                    'aanwijzing_deadline' => date('Y-m-d H:i:s', $aanwijzingTs),
                    'bid_deadline'        => date('Y-m-d H:i:s', $deadlineTs),
                    'evaluation_deadline' => date('Y-m-d H:i:s', $deadlineTs + (5 * 86400)),
                    'bids_count'          => 0,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);

                if ($storedFloorPlan !== null) {
                    $db->insert('documents', [
                        'project_id'        => $projectId,
                        'documentable_type' => 'App\\Models\\Project',
                        'documentable_id'   => $projectId,
                        'category'          => 'floor_plan',
                        'title'             => 'Denah / Lampiran Proyek',
                        'disk'              => 'local',
                        'path'              => $storedFloorPlan['path'],
                        'original_name'     => $storedFloorPlan['original_name'],
                        'mime_type'         => $storedFloorPlan['mime_type'],
                        'size_bytes'        => $storedFloorPlan['size_bytes'],
                        'checksum_sha256'   => $storedFloorPlan['checksum'],
                        'version'           => 1,
                        'visibility'        => 'project_members',
                        'uploaded_by'       => $uid,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                }

                AuditService::record('project.created', 'App\\Models\\Project', $projectId, null, [
                    'code'   => $code,
                    'title'  => $data['title'],
                    'budget' => $data['budget_ceiling'],
                ], "Proyek {$code} diajukan untuk moderasi tender.");

                return $tid;
            });
        } catch (\Throwable $e) {
            if ($storedFloorPlan !== null && !empty($storedFloorPlan['abs_path'])) {
                @unlink((string) $storedFloorPlan['abs_path']);
            }
            log_app('warning', 'Gagal membuat proyek/tender: ' . $e->getMessage());
            Session::flashInput($request->all());
            back('error', 'Gagal menyimpan proyek baru. Silakan coba lagi.');
        }

        (new NotificationService())->notifyAdmins(
            'tender.submitted',
            'Moderasi Tender Baru',
            "Proyek {$data['title']} ({$code}) menunggu persetujuan publikasi Admin.",
            'App\\Models\\Tender',
            $tenderId
        );

        redirect(route('klien.projects.index'), 'success', 'Proyek dan draf tender berhasil diajukan! Menunggu persetujuan moderasi Admin agar tampil di Bursa Tender.');
    }
}
