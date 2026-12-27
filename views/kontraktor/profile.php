<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Profil Perusahaan & Legalitas');
View::startSection('page-title', 'Profil Perusahaan & Verifikasi Legalitas');
View::startSection('page-subtitle', 'Lengkapi identitas badan usaha, spesialisasi, rekening pencairan Escrow, dan dokumen legalitas (NIB/SIUJK/SBU/NPWP)');
View::startSection('page-actions');
?>
<a href="<?= e(route('kontraktor.portfolio.index')) ?>" class="btn btn-outline btn-sm">Kelola Portofolio &amp; Jasa &rarr;</a>
<?php
View::endSection();
View::startSection('content');
$docTypes = [
    'nib'            => 'NIB (Nomor Induk Berusaha)',
    'siujk'          => 'SIUJK / Izin Usaha Konstruksi',
    'sbu'            => 'SBU (Sertifikat Badan Usaha)',
    'npwp'           => 'NPWP Perusahaan',
    'akta_pendirian' => 'Akta Pendirian & SK Kemenkumham',
    'ktp_direktur'   => 'KTP Direktur / Penanggung Jawab',
    'sertifikat_k3'  => 'Sertifikat K3 Konstruksi',
    'other'          => 'Dokumen Pendukung Lainnya',
];
?>
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
        <div>
            <h3>Status Verifikasi Badan Usaha</h3>
            <p class="small muted">Slug publik: <a href="<?= e(route('public.contractors.show', $profile['slug'])) ?>" target="_blank" rel="noopener noreferrer" class="mono">/kontraktor/<?= e($profile['slug']) ?></a></p>
        </div>
        <?= status_badge((string) $profile['verification_status'], 'verification') ?>
    </div>
    <?php if (!empty($profile['rejection_reason'])): ?>
        <div class="card-body" style="padding-top:0;">
            <div class="alert alert-error" style="margin-bottom:0;"><div><strong>Catatan Admin:</strong> <?= e($profile['rejection_reason']) ?></div></div>
        </div>
    <?php endif; ?>
</div>

<div class="grid-2" style="gap:1.25rem;align-items:start;">
    <form method="POST" action="<?= e(route('kontraktor.profile.update')) ?>" class="card">
        <?= csrf_field() ?>
        <?= method_field('PUT') ?>
        <div class="card-header">
            <div><h3>Identitas, Spesialisasi &amp; Rekening Bank</h3><p class="small muted">Rekening bank wajib diisi sebelum Admin dapat mencairkan dana Escrow</p></div>
        </div>
        <div class="card-body form-stack">
            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Nama Perusahaan *</label>
                    <input type="text" name="company_name" class="input" required value="<?= e(old('company_name', $profile['company_name'])) ?>">
                    <?php if ($err = error_msg('company_name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label class="label">Bentuk Badan Usaha *</label>
                    <select name="business_entity" class="select" required>
                        <?php foreach (['PT', 'CV', 'UD', 'Koperasi', 'Perorangan'] as $be): ?>
                            <option value="<?= e($be) ?>" <?= old('business_entity', $profile['business_entity']) === $be ? 'selected' : '' ?>><?= e($be) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Nomor NIB</label>
                    <input type="text" name="nib" class="input mono" value="<?= e(old('nib', $profile['nib'])) ?>" placeholder="13 digit NIB OSS">
                </div>
                <div class="field">
                    <label class="label">Nomor NPWP</label>
                    <input type="text" name="npwp" class="input mono" value="<?= e(old('npwp', $profile['npwp'])) ?>" placeholder="00.000.000.0-000.000">
                </div>
            </div>

            <div class="grid-3" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Kualifikasi SBU</label>
                    <select name="business_qualification" class="select">
                        <option value="">-- Pilih --</option>
                        <?php foreach (['kecil' => 'Kecil', 'menengah' => 'Menengah', 'besar' => 'Besar'] as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= old('business_qualification', $profile['business_qualification'] ?? '') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Tahun Berdiri</label>
                    <input type="number" name="established_year" class="input" min="1950" max="2030" value="<?= e(old('established_year', $profile['established_year'])) ?>">
                </div>
                <div class="field">
                    <label class="label">Jumlah Personel</label>
                    <input type="number" name="employee_count" class="input" min="1" value="<?= e(old('employee_count', $profile['employee_count'])) ?>">
                </div>
            </div>

            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Provinsi Domisili</label>
                    <select name="province_id" id="cp-province" class="select">
                        <option value="">-- Pilih Provinsi --</option>
                        <?php foreach ($provinces as $prov): ?>
                            <option value="<?= e($prov['id']) ?>" <?= (string) old('province_id', $profile['province_id']) === (string) $prov['id'] ? 'selected' : '' ?>><?= e($prov['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Kabupaten / Kota</label>
                    <select name="regency_id" id="cp-regency" class="select" data-selected="<?= e(old('regency_id', $profile['regency_id'])) ?>">
                        <option value="">-- Pilih Kab/Kota --</option>
                    </select>
                </div>
            </div>

            <div class="field">
                <label class="label">Alamat Kantor</label>
                <input type="text" name="address" class="input" value="<?= e(old('address', $profile['address'])) ?>">
            </div>

            <div class="field">
                <label class="label">Website Perusahaan (Opsional)</label>
                <input type="url" name="website" class="input <?= has_error('website') ? 'is-invalid' : '' ?>" placeholder="https://perusahaan.co.id" value="<?= e(old('website', $profile['website'])) ?>">
                <?php if ($err = error_msg('website')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>

            <div class="field">
                <label class="label">Deskripsi &amp; Pengalaman Perusahaan</label>
                <textarea name="description" class="textarea" rows="3"><?= e(old('description', $profile['description'])) ?></textarea>
            </div>

            <div class="field">
                <label class="label">Spesialisasi Pekerjaan Konstruksi</label>
                <div style="display:flex;flex-wrap:wrap;gap:.45rem;">
                    <?php foreach ($specializations as $sp): ?>
                        <?php $checked = in_array((int) $sp['id'], $selectedSpecs, true); ?>
                        <label class="pill-check">
                            <input type="checkbox" name="specializations[]" value="<?= (int) $sp['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                            <span><?= e($sp['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <hr style="border:none;border-top:1px solid var(--border);margin:.25rem 0;">
            <div>
                <h4 style="margin:0 0 .25rem;">Rekening Bank Pencairan Dana Escrow</h4>
                <p class="small muted" style="margin:0;">Perubahan rekening pada akun terverifikasi akan dicatat di Audit Log &amp; mengirim notifikasi ke Admin.</p>
            </div>

            <div class="grid-3" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Nama Bank</label>
                    <input type="text" name="bank_name" class="input" placeholder="BCA / Mandiri / BRI / BNI" value="<?= e(old('bank_name', $profile['bank_name'])) ?>">
                </div>
                <div class="field">
                    <label class="label">Nomor Rekening</label>
                    <input type="text" name="bank_account_number" class="input mono" value="<?= e(old('bank_account_number', $profile['bank_account_number'])) ?>">
                </div>
                <div class="field">
                    <label class="label">Atas Nama Rekening</label>
                    <input type="text" name="bank_account_holder" class="input" value="<?= e(old('bank_account_holder', $profile['bank_account_holder'])) ?>">
                </div>
            </div>

            <div>
                <button type="submit" class="btn btn-primary">Simpan Perubahan Profil</button>
            </div>
        </div>
    </form>

    <div class="stack">
        <form method="POST" action="<?= e(route('kontraktor.profile.documents.store')) ?>" enctype="multipart/form-data" class="card">
            <?= csrf_field() ?>
            <div class="card-header">
                <div><h3>Unggah Dokumen Legalitas</h3><p class="small muted">Format PDF/JPG/PNG maks. 10 MB. Otomatis mengajukan verifikasi Admin.</p></div>
            </div>
            <div class="card-body form-stack">
                <div class="field">
                    <label class="label">Jenis Dokumen *</label>
                    <select name="type" class="select" required>
                        <?php foreach ($docTypes as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid-2" style="gap:.85rem;">
                    <div class="field">
                        <label class="label">Nomor Dokumen</label>
                        <input type="text" name="document_number" class="input mono" placeholder="Opsional">
                    </div>
                    <div class="field">
                        <label class="label">Masa Berlaku (Jika Ada)</label>
                        <input type="date" name="expires_at" class="input">
                    </div>
                </div>
                <div class="field">
                    <label class="label">Berkas Dokumen *</label>
                    <input type="file" name="document" class="input" accept=".pdf,.jpg,.jpeg,.png" required>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Unggah &amp; Ajukan Verifikasi</button>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-header"><h3>Dokumen Legalitas Terunggah (<?= count($documents) ?>)</h3></div>
            <?php if (empty($documents)): ?>
                <div class="card-empty">Belum ada dokumen legalitas diunggah. Unggah minimal NIB/NPWP/SIUJK untuk mulai verifikasi.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Dokumen</th><th>Status</th><th class="right">Berkas</th></tr></thead>
                        <tbody>
                            <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="cell-title"><?= e($docTypes[$doc['type']] ?? strtoupper((string) $doc['type'])) ?></div>
                                        <div class="cell-sub mono"><?= e($doc['document_number'] ?: $doc['original_name']) ?></div>
                                        <?php if (!empty($doc['review_notes'])): ?>
                                            <div class="cell-sub" style="color:var(--rose);"><?= e($doc['review_notes']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= status_badge((string) $doc['status'], 'verification') ?></td>
                                    <td class="right"><a href="<?= e(route('legal-documents.download', $doc['id'])) ?>" class="btn btn-outline btn-sm">Unduh</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php View::endSection(); ?>

<?php View::startPush('scripts'); ?>
<script>
(function () {
    const regencies = <?= json_encode($regencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    const provSel = document.getElementById('cp-province');
    const regSel = document.getElementById('cp-regency');
    if (!provSel || !regSel) return;

    function populate(provId, selectedId) {
        regSel.innerHTML = '<option value="">-- Pilih Kab/Kota --</option>';
        regencies.filter(r => String(r.province_id) === String(provId)).forEach(r => {
            const opt = document.createElement('option');
            opt.value = r.id;
            opt.textContent = r.name;
            if (String(r.id) === String(selectedId)) opt.selected = true;
            regSel.appendChild(opt);
        });
    }
    populate(provSel.value, regSel.dataset.selected || '');
    provSel.addEventListener('change', () => populate(provSel.value, ''));
})();
</script>
<?php View::endPush(); ?>
