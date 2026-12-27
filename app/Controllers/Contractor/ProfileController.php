<?php

declare(strict_types=1);

namespace App\Controllers\Contractor;

use App\Services\AuditService;
use App\Services\NotificationService;
use Core\Auth;
use Core\Request;
use Core\Session;
use Core\Validator;

final class ProfileController
{
    public function edit(Request $request): string
    {
        $db = db();
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];
        $documents = $db->fetchAll('SELECT * FROM contractor_documents WHERE contractor_profile_id = ? ORDER BY id DESC', [$cid]);
        $specializations = $db->fetchAll('SELECT * FROM specializations WHERE is_active = 1 ORDER BY name ASC');
        $selectedSpecs = array_map('intval', array_column(
            $db->fetchAll('SELECT specialization_id FROM contractor_specializations WHERE contractor_profile_id = ?', [$cid]),
            'specialization_id'
        ));
        $provinces = $db->fetchAll('SELECT * FROM provinces ORDER BY name ASC');
        $regencies = $db->fetchAll('SELECT id, province_id, name FROM regencies ORDER BY name ASC');

        return view('kontraktor.profile', compact('profile', 'documents', 'specializations', 'selectedSpecs', 'provinces', 'regencies'));
    }

    public function update(Request $request): never
    {
        $db = db();
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];

        $v = new Validator($request->all(), [
            'company_name'        => 'required|string|min:3|max:150',
            'business_entity'     => 'required|in:PT,CV,UD,Koperasi,Perorangan',
            'npwp'                => 'nullable|string|max:25',
            'nib'                 => 'nullable|string|max:20',
            'business_qualification' => 'nullable|in:kecil,menengah,besar',
            'established_year'    => 'nullable|integer|between:1950,2030',
            'employee_count'      => 'nullable|integer|min:1|max:1000000',
            'description'         => 'nullable|string|max:2000',
            'address'             => 'nullable|string|max:500',
            'province_id'         => 'nullable|string|exists:provinces,id',
            'regency_id'          => 'nullable|string|exists:regencies,id',
            'website'             => 'nullable|url|max:191',
            'bank_name'           => 'nullable|string|max:60',
            'bank_account_number' => 'nullable|string|max:30',
            'bank_account_holder' => 'nullable|string|max:150',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $data = $v->validated();
        if (!empty($data['regency_id']) && !empty($data['province_id'])) {
            $regOk = $db->fetch('SELECT id FROM regencies WHERE id = ? AND province_id = ? LIMIT 1', [$data['regency_id'], $data['province_id']]);
            if (!$regOk) {
                Session::flashErrors(['regency_id' => 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.']);
                Session::flashInput($request->all());
                back('error', 'Kabupaten/Kota tidak sesuai dengan provinsi yang dipilih.');
            }
        }
        $now = now_str();

        $bankChanged = ($data['bank_name'] !== $profile['bank_name'])
            || ($data['bank_account_number'] !== $profile['bank_account_number'])
            || ($data['bank_account_holder'] !== $profile['bank_account_holder']);
        $legalChanged = ($data['npwp'] !== $profile['npwp']) || ($data['nib'] !== $profile['nib']);

        $upd = [
            'company_name'        => $data['company_name'],
            'business_entity'     => $data['business_entity'],
            'npwp'                => $data['npwp'] ?: null,
            'nib'                 => $data['nib'] ?: null,
            'business_qualification' => $data['business_qualification'] ?: null,
            'established_year'    => $data['established_year'] ? (int) $data['established_year'] : null,
            'employee_count'      => $data['employee_count'] ? (int) $data['employee_count'] : null,
            'description'         => $data['description'] ?: null,
            'address'             => $data['address'] ?: null,
            'province_id'         => $data['province_id'] ?: null,
            'regency_id'          => $data['regency_id'] ?: null,
            'website'             => $data['website'] ?: null,
            'bank_name'           => $data['bank_name'] ?: null,
            'bank_account_number' => $data['bank_account_number'] ?: null,
            'bank_account_holder' => $data['bank_account_holder'] ?: null,
            'updated_at'          => $now,
        ];
        if ($bankChanged) {
            $upd['bank_updated_at'] = $now;
        }
        if ($legalChanged) {
            $upd['legal_updated_at'] = $now;
        }

        $specs = $request->input('specializations', []);
        $db->transaction(function () use ($db, $upd, $cid, $specs): void {
            $db->update('contractor_profiles', $upd, 'id = ?', [$cid]);
            if (is_array($specs)) {
                $db->delete('contractor_specializations', 'contractor_profile_id = ?', [$cid]);
                foreach ($specs as $spId) {
                    $idInt = (int) $spId;
                    if ($idInt > 0) {
                        $db->query('INSERT IGNORE INTO contractor_specializations (contractor_profile_id, specialization_id) VALUES (?, ?)', [$cid, $idInt]);
                    }
                }
            }
        });

        // Audit & alert ke Admin bila kontraktor terverifikasi mengubah rekening/legalitas
        if ($profile['verification_status'] === 'verified' && ($bankChanged || $legalChanged)) {
            AuditService::record('contractor.sensitive_profile_updated', 'App\\Models\\ContractorProfile', $cid, [
                'bank_account_number' => $profile['bank_account_number'],
                'nib'                 => $profile['nib'],
            ], [
                'bank_account_number' => $upd['bank_account_number'],
                'nib'                 => $upd['nib'],
            ], "Kontraktor terverifikasi {$profile['company_name']} mengubah data rekening/legalitas.");

            (new NotificationService())->notifyAdmins(
                'contractor.sensitive_update',
                'Peringatan Perubahan Data Sensitif Kontraktor',
                "Kontraktor terverifikasi {$data['company_name']} mengubah data rekening bank atau legalitas (NIB/NPWP).",
                'App\\Models\\ContractorProfile',
                $cid
            );
        }

        Auth::resetCache();
        redirect(route('kontraktor.profile.edit'), 'success', 'Profil perusahaan berhasil diperbarui.');
    }

    public function uploadDocument(Request $request): never
    {
        $db = db();
        $profile = Auth::contractorProfile();
        if (!$profile) {
            abort_http(403);
        }
        $cid = (int) $profile['id'];

        $v = new Validator($request->all(), [
            'type'            => 'required|in:nib,siujk,sbu,npwp,akta_pendirian,ktp_direktur,sertifikat_k3,other',
            'document_number' => 'nullable|string|max:100',
            'expires_at'      => 'nullable|date',
        ]);
        if ($v->fails()) {
            Session::flashErrors($v->errors());
            Session::flashInput($request->all());
            back('error', $v->firstError());
        }

        $fileErr = Validator::validateFile($request->file('document'), ['pdf', 'jpg', 'jpeg', 'png'], 10240, true);
        if ($fileErr !== null) {
            back('error', $fileErr);
        }

        try {
            $stored = store_uploaded_file((array) $request->file('document'), "legal/{$cid}", false);
        } catch (\Throwable $e) {
            log_app('warning', 'Gagal memproses unggahan dokumen legal kontraktor: ' . $e->getMessage());
            back('error', 'File dokumen tidak dapat diproses atau rusak. Gunakan PDF/JPG/PNG yang valid.');
        }
        $now = now_str();
        $data = $v->validated();
        $notifySubmitted = false;

        try {
            $db->transaction(function () use ($db, $cid, $data, $stored, $now, $profile, &$notifySubmitted): void {
                $db->insert('contractor_documents', [
                    'contractor_profile_id' => $cid,
                    'type'                  => $data['type'],
                    'document_number'       => $data['document_number'] ?: null,
                    'file_path'             => $stored['path'],
                    'original_name'         => $stored['original_name'],
                    'expires_at'            => !empty($data['expires_at']) ? (Validator::parseStrictDate((string) $data['expires_at'])?->format('Y-m-d')) : null,
                    'status'                => 'pending',
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);

                if (in_array((string) $profile['verification_status'], ['unverified', 'rejected'], true)) {
                    $db->update('contractor_profiles', [
                        'verification_status'       => 'pending',
                        'verification_submitted_at' => $now,
                        'updated_at'                => $now,
                    ], 'id = ?', [$cid]);
                    $notifySubmitted = true;
                }
            });
        } catch (\Throwable $e) {
            @unlink($stored['abs_path']);
            log_app('warning', 'Gagal menyimpan dokumen legal kontraktor: ' . $e->getMessage());
            back('error', 'Gagal menyimpan dokumen legalitas. Silakan coba lagi.');
        }

        if ($notifySubmitted) {
            (new NotificationService())->notifyAdmins(
                'contractor.verification_submitted',
                'Pengajuan Verifikasi Kontraktor Baru',
                "{$profile['company_name']} mengunggah dokumen legalitas dan menunggu verifikasi Admin.",
                'App\\Models\\ContractorProfile',
                $cid
            );
        }

        Auth::resetCache();
        redirect(route('kontraktor.profile.edit'), 'success', 'Dokumen legalitas berhasil diunggah dan masuk antrean verifikasi Admin.');
    }
}
