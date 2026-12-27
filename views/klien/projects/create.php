<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Buat Proyek & Open Tender');
View::startSection('page-title', 'Buat Proyek & Ajukan Open Tender');
View::startSection('page-subtitle', 'Lengkapi spesifikasi bangunan, lokasi peta Leaflet, dan pagu anggaran untuk dimoderasi Admin');
View::startPush('head');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<?php
View::endPush();
View::startSection('content');
?>
<form method="POST" action="<?= e(route('klien.projects.store')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid-main">
        <div class="stack">
            <div class="card card-body form-stack">
                <h3 class="card-title" style="margin-bottom:.15rem;">1. Spesifikasi Proyek</h3>
                <div class="field">
                    <label for="title">Judul Proyek</label>
                    <input id="title" name="title" type="text" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" placeholder="Contoh: Pembangunan Rumah Minimalis 2 Lantai" required>
                    <?php if ($err = error_msg('title')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="grid-3">
                    <div class="field">
                        <label>Spesialisasi</label>
                        <?php $selSpec = (string) old('specialization_id', (string) ($prefill['specialization_id'] ?? '')); ?>
                        <select name="specialization_id" class="select <?= has_error('specialization_id') ? 'is-invalid' : '' ?>" required>
                            <?php foreach ($specializations as $sp): ?>
                                <option value="<?= (int) $sp['id'] ?>" <?= $selSpec === (string) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($err = error_msg('specialization_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                    <div class="field">
                        <label>Jenis Bangunan</label>
                        <select name="building_type" class="select" required>
                            <?php foreach (['rumah_tinggal' => 'Rumah Tinggal', 'ruko' => 'Ruko', 'gedung_kantor' => 'Gedung Kantor', 'gudang' => 'Gudang', 'fasilitas_umum' => 'Fasilitas Umum', 'infrastruktur' => 'Infrastruktur', 'interior' => 'Interior', 'lainnya' => 'Lainnya'] as $k => $lbl): ?>
                                <option value="<?= $k ?>" <?= old('building_type', 'rumah_tinggal') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Jenis Pekerjaan</label>
                        <select name="work_type" class="select" required>
                            <option value="new_build" <?= old('work_type', 'new_build') === 'new_build' ? 'selected' : '' ?>>Bangun Baru</option>
                            <option value="renovation" <?= old('work_type') === 'renovation' ? 'selected' : '' ?>>Renovasi</option>
                            <option value="extension" <?= old('work_type') === 'extension' ? 'selected' : '' ?>>Perluasan</option>
                            <option value="repair" <?= old('work_type') === 'repair' ? 'selected' : '' ?>>Perbaikan</option>
                        </select>
                    </div>
                </div>
                <div class="grid-4">
                    <div class="field"><label>Luas Tanah (m&sup2;)</label><input name="land_area_m2" type="number" min="1" class="input" value="<?= e(old('land_area_m2')) ?>"></div>
                    <div class="field"><label>Luas Bangunan (m&sup2;)</label><input name="building_area_m2" type="number" min="1" class="input" value="<?= e(old('building_area_m2', $prefill['area'])) ?>"></div>
                    <div class="field"><label>Jumlah Lantai</label><input name="floors" type="number" min="1" max="30" class="input" value="<?= e(old('floors', (string) $prefill['floors'])) ?>" required></div>
                    <div class="field">
                        <label>Kelas Material</label>
                        <select name="material_class" class="select" required>
                            <option value="standard" <?= old('material_class', $prefill['material']) === 'standard' ? 'selected' : '' ?>>Standar</option>
                            <option value="medium" <?= old('material_class', $prefill['material']) === 'medium' ? 'selected' : '' ?>>Menengah</option>
                            <option value="luxury" <?= old('material_class', $prefill['material']) === 'luxury' ? 'selected' : '' ?>>Premium</option>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label>Deskripsi Pekerjaan &amp; Ruang Lingkup (min. 20 karakter)</label>
                    <textarea name="description" class="textarea <?= has_error('description') ? 'is-invalid' : '' ?>" style="min-height:110px;" placeholder="Uraikan kebutuhan bangunan, material yang diinginkan, dan detail pekerjaan..." required><?= e(old('description')) ?></textarea>
                    <?php if ($err = error_msg('description')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label>Syarat Kualifikasi Kontraktor (opsional)</label>
                    <textarea name="requirements" class="textarea" style="min-height:65px;" placeholder="Contoh: Berpengalaman bangun rumah 2 lantai, melampirkan RAB rinci"><?= e(old('requirements')) ?></textarea>
                </div>
            </div>

            <div class="card card-body form-stack">
                <h3 class="card-title" style="margin-bottom:.15rem;">2. Lokasi Proyek &amp; Peta Koordinat</h3>
                <div class="grid-2">
                    <div class="field">
                        <label for="province_id">Provinsi</label>
                        <?php $selProv = (string) old('province_id', (string) ($prefill['province_id'] ?? '')); ?>
                        <select id="province_id" name="province_id" class="select <?= has_error('province_id') ? 'is-invalid' : '' ?>" required onchange="filterRegencies()">
                            <option value="">— Pilih Provinsi —</option>
                            <?php foreach ($provinces as $pr): ?>
                                <option value="<?= e($pr['id']) ?>" <?= $selProv === (string) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($err = error_msg('province_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="regency_id">Kabupaten / Kota</label>
                        <select id="regency_id" name="regency_id" class="select <?= has_error('regency_id') ? 'is-invalid' : '' ?>" required>
                            <option value="">— Pilih Kabupaten/Kota —</option>
                        </select>
                        <?php if ($err = error_msg('regency_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="field">
                    <label>Alamat Lengkap Lokasi Proyek</label>
                    <input name="address" type="text" class="input <?= has_error('address') ? 'is-invalid' : '' ?>" value="<?= e(old('address')) ?>" placeholder="Jl. Contoh No. 10, Kecamatan..." required>
                    <?php if ($err = error_msg('address')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label>Klik Peta untuk Menentukan Titik Koordinat Lokasi (Leaflet / OpenStreetMap)</label>
                    <div id="project-create-map" class="map-box" style="height:240px;margin-bottom:.5rem;"></div>
                    <div class="grid-2">
                        <input id="latitude" name="latitude" type="text" class="input mono small" value="<?= e(old('latitude', (string) config('map.default_lat', '-6.9174639'))) ?>" placeholder="Latitude">
                        <input id="longitude" name="longitude" type="text" class="input mono small" value="<?= e(old('longitude', (string) config('map.default_lng', '107.6191228'))) ?>" placeholder="Longitude">
                    </div>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card card-body form-stack">
                <h3 class="card-title" style="margin-bottom:.15rem;">3. Anggaran &amp; Jadwal Tender</h3>
                <div class="field">
                    <label for="budget_ceiling">Pagu Anggaran Maksimal (Rp)</label>
                    <input id="budget_ceiling" name="budget_ceiling" type="text" inputmode="numeric" data-rupiah class="input <?= has_error('budget_ceiling') ? 'is-invalid' : '' ?>" value="<?= e(old('budget_ceiling', $prefill['budget'] ?: '')) ?>" placeholder="Contoh: 150.000.000" required>
                    <?php if ($err = error_msg('budget_ceiling')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="expected_duration_days">Target Durasi Pengerjaan (Hari)</label>
                    <input id="expected_duration_days" name="expected_duration_days" type="number" min="7" max="1095" class="input <?= has_error('expected_duration_days') ? 'is-invalid' : '' ?>" value="<?= e(old('expected_duration_days', '120')) ?>" required>
                    <?php if ($err = error_msg('expected_duration_days')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="expected_start_date">Rencana Tanggal Mulai</label>
                    <input id="expected_start_date" name="expected_start_date" type="date" class="input <?= has_error('expected_start_date') ? 'is-invalid' : '' ?>" value="<?= e(old('expected_start_date', today_str(14))) ?>">
                    <?php if ($err = error_msg('expected_start_date')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="bid_deadline">Batas Waktu Penawaran (Deadline)</label>
                    <input id="bid_deadline" name="bid_deadline" type="date" class="input <?= has_error('bid_deadline') ? 'is-invalid' : '' ?>" value="<?= e(old('bid_deadline', today_str(10))) ?>" required>
                    <?php if ($err = error_msg('bid_deadline')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="floor_plan">Lampiran Denah / Foto Lokasi (PDF/JPG/PNG, maks 5 MB)</label>
                    <input id="floor_plan" name="floor_plan" type="file" accept=".pdf,.jpg,.jpeg,.png" class="input">
                </div>
                <button type="submit" class="btn btn-primary btn-block">Ajukan Tender Proyek</button>
            </div>
        </div>
    </div>
</form>
<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    var allRegencies = <?= json_encode($regencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var oldRegency = <?= json_encode((string) old('regency_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    function filterRegencies() {
        var pid = document.getElementById('province_id').value;
        var sel = document.getElementById('regency_id');
        sel.innerHTML = '<option value="">— Pilih Kabupaten/Kota —</option>';
        allRegencies.filter(function (r) { return String(r.province_id) === String(pid); }).forEach(function (r) {
            var opt = document.createElement('option');
            opt.value = r.id; opt.textContent = r.name;
            if (String(r.id) === String(oldRegency)) opt.selected = true;
            sel.appendChild(opt);
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        filterRegencies();
        var mapEl = document.getElementById('project-create-map');
        if (!mapEl || typeof L === 'undefined') {
            if (mapEl) mapEl.innerHTML = '<div class="card-empty" style="padding:3rem 1rem;">Peta lokasi sementara tidak dapat dimuat; Anda tetap bisa mengisi koordinat secara manual.</div>';
            return;
        }
        var latIn = document.getElementById('latitude'), lngIn = document.getElementById('longitude');
        var lat = parseFloat(latIn.value) || <?= (float) config('map.default_lat', -6.9175) ?>, lng = parseFloat(lngIn.value) || <?= (float) config('map.default_lng', 107.6191) ?>;
        var map = L.map('project-create-map').setView([lat, lng], 11);
        L.tileLayer(<?= json_encode((string) config('map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')) ?>, { attribution: '&copy; OpenStreetMap' }).addTo(map);
        var marker = L.marker([lat, lng], { draggable: true }).addTo(map);
        function setPos(la, ln) { latIn.value = la.toFixed(7); lngIn.value = ln.toFixed(7); marker.setLatLng([la, ln]); }
        map.on('click', function (e) { setPos(e.latlng.lat, e.latlng.lng); });
        marker.on('dragend', function () { var p = marker.getLatLng(); setPos(p.lat, p.lng); });
    });
</script>
<?php View::endPush(); ?>
