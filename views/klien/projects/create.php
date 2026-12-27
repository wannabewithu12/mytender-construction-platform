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
                    <label for="address">Alamat Lengkap Lokasi Proyek</label>
                    <input id="address" name="address" type="text" class="input <?= has_error('address') ? 'is-invalid' : '' ?>" value="<?= e(old('address')) ?>" placeholder="Jl. Contoh No. 10, Kecamatan..." required>
                    <?php if ($err = error_msg('address')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label>Klik Peta atau Geser Pin untuk Mengisi Koordinat &amp; Alamat Otomatis (Leaflet / OpenStreetMap)</label>
                    <div id="project-create-map" class="map-box" style="height:240px;margin-bottom:.5rem;"></div>
                    <div class="grid-2">
                        <input id="latitude" name="latitude" type="text" class="input mono small" value="<?= e(old('latitude', (string) config('map.default_lat', '-6.9174639'))) ?>" placeholder="Latitude">
                        <input id="longitude" name="longitude" type="text" class="input mono small" value="<?= e(old('longitude', (string) config('map.default_lng', '107.6191228'))) ?>" placeholder="Longitude">
                    </div>
                    <div id="map-geocode-status" class="small muted" style="margin-top:.35rem;">Klik peta atau tekan/geser pin untuk mengisi Provinsi, Kabupaten/Kota, dan Alamat secara otomatis.</div>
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
    var allProvinces = <?= json_encode(array_map(static fn (array $p): array => ['id' => (string) $p['id'], 'name' => (string) $p['name']], $provinces), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var allRegencies = <?= json_encode($regencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var oldRegency = <?= json_encode((string) old('regency_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    function filterRegencies(selectedRegencyId) {
        var pid = document.getElementById('province_id').value;
        var sel = document.getElementById('regency_id');
        var targetId = typeof selectedRegencyId === 'string' ? selectedRegencyId : (sel.value || oldRegency);
        sel.innerHTML = '<option value="">— Pilih Kabupaten/Kota —</option>';
        allRegencies.filter(function (r) { return String(r.province_id) === String(pid); }).forEach(function (r) {
            var opt = document.createElement('option');
            opt.value = r.id;
            opt.textContent = r.name;
            if (targetId && String(r.id) === String(targetId)) opt.selected = true;
            sel.appendChild(opt);
        });
    }

    (function () {
        var ISO_TO_PROV_ID = {
            'ID-AC': '11', 'ID-SU': '12', 'ID-SB': '13', 'ID-RI': '14', 'ID-JA': '15',
            'ID-SS': '16', 'ID-BE': '17', 'ID-LA': '18', 'ID-BB': '19', 'ID-KR': '21',
            'ID-JK': '31', 'ID-JB': '32', 'ID-JT': '33', 'ID-YO': '34', 'ID-JI': '35',
            'ID-BT': '36', 'ID-BA': '51', 'ID-NB': '52', 'ID-NT': '53', 'ID-KB': '61',
            'ID-KT': '62', 'ID-KS': '63', 'ID-KI': '64', 'ID-KU': '65', 'ID-SA': '71',
            'ID-ST': '72', 'ID-SN': '73', 'ID-SG': '74', 'ID-GO': '75', 'ID-SR': '76',
            'ID-MA': '81', 'ID-MU': '82', 'ID-PA': '91', 'ID-PB': '92', 'ID-PS': '93',
            'ID-PT': '94', 'ID-PP': '95', 'ID-PD': '96'
        };

        var PROV_ALIASES = {
            'DAERAH KHUSUS IBUKOTA JAKARTA': 'DKI JAKARTA',
            'SPECIAL CAPITAL REGION OF JAKARTA': 'DKI JAKARTA',
            'JAKARTA': 'DKI JAKARTA',
            'DI YOGYAKARTA': 'DAERAH ISTIMEWA YOGYAKARTA',
            'SPECIAL REGION OF YOGYAKARTA': 'DAERAH ISTIMEWA YOGYAKARTA',
            'YOGYAKARTA': 'DAERAH ISTIMEWA YOGYAKARTA',
            'WEST JAVA': 'JAWA BARAT',
            'CENTRAL JAVA': 'JAWA TENGAH',
            'EAST JAVA': 'JAWA TIMUR',
            'NORTH SUMATRA': 'SUMATERA UTARA',
            'WEST SUMATRA': 'SUMATERA BARAT',
            'SOUTH SUMATRA': 'SUMATERA SELATAN',
            'BANGKA BELITUNG ISLANDS': 'KEPULAUAN BANGKA BELITUNG',
            'RIAU ISLANDS': 'KEPULAUAN RIAU',
            'WEST NUSA TENGGARA': 'NUSA TENGGARA BARAT',
            'EAST NUSA TENGGARA': 'NUSA TENGGARA TIMUR',
            'WEST KALIMANTAN': 'KALIMANTAN BARAT',
            'CENTRAL KALIMANTAN': 'KALIMANTAN TENGAH',
            'SOUTH KALIMANTAN': 'KALIMANTAN SELATAN',
            'EAST KALIMANTAN': 'KALIMANTAN TIMUR',
            'NORTH KALIMANTAN': 'KALIMANTAN UTARA',
            'NORTH SULAWESI': 'SULAWESI UTARA',
            'CENTRAL SULAWESI': 'SULAWESI TENGAH',
            'SOUTH SULAWESI': 'SULAWESI SELATAN',
            'SOUTHEAST SULAWESI': 'SULAWESI TENGGARA',
            'WEST SULAWESI': 'SULAWESI BARAT',
            'NORTH MALUKU': 'MALUKU UTARA',
            'WEST PAPUA': 'PAPUA BARAT',
            'SOUTH PAPUA': 'PAPUA SELATAN',
            'CENTRAL PAPUA': 'PAPUA TENGAH',
            'HIGHLAND PAPUA': 'PAPUA PEGUNUNGAN',
            'SOUTHWEST PAPUA': 'PAPUA BARAT DAYA'
        };

        var REGENCY_ALIASES = {
            'CENTRAL JAKARTA': 'JAKARTA PUSAT',
            'NORTH JAKARTA': 'JAKARTA UTARA',
            'WEST JAKARTA': 'JAKARTA BARAT',
            'SOUTH JAKARTA': 'JAKARTA SELATAN',
            'EAST JAKARTA': 'JAKARTA TIMUR',
            'THOUSAND ISLANDS': 'KEPULAUAN SERIBU'
        };

        function normText(s) {
            return String(s || '')
                .toUpperCase()
                .replace(/[^A-Z0-9\s]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function stripRegionPrefix(s) {
            return normText(s)
                .replace(/^(KABUPATEN|KAB|KOTA|ADMINISTRASI|ADM|REGENCY|CITY|MUNICIPALITY|PROVINSI|PROVINCE)\s+/g, '')
                .replace(/^(KABUPATEN|KAB|KOTA|ADMINISTRASI|ADM)\s+/g, '')
                .replace(/\s+(REGENCY|CITY)$/g, '')
                .trim();
        }

        function matchProvinceId(addr) {
            var iso = String(addr['ISO3166-2-lvl4'] || '').toUpperCase().trim();
            if (iso && ISO_TO_PROV_ID[iso]) {
                return ISO_TO_PROV_ID[iso];
            }
            var rawState = normText(addr.state || addr.region || '');
            if (!rawState) return '';
            var cleanState = rawState.replace(/^PROVINSI\s+/, '').trim();
            var aliased = PROV_ALIASES[cleanState] || cleanState;

            for (var i = 0; i < allProvinces.length; i++) {
                var pName = normText(allProvinces[i].name);
                if (pName === aliased || pName === cleanState) return allProvinces[i].id;
            }
            for (var j = 0; j < allProvinces.length; j++) {
                var pName2 = normText(allProvinces[j].name);
                if (pName2.indexOf(aliased) !== -1 || aliased.indexOf(pName2) !== -1) return allProvinces[j].id;
            }
            return '';
        }

        function matchRegencyId(provId, addr) {
            if (!provId) return '';
            var list = allRegencies.filter(function (r) { return String(r.province_id) === String(provId); });
            if (!list.length) return '';

            var candidates = [
                { val: addr.city, hint: 'KOTA' },
                { val: addr.county, hint: 'KABUPATEN' },
                { val: addr.municipality, hint: '' },
                { val: addr.city_district, hint: '' },
                { val: addr.town, hint: '' },
                { val: addr.state_district, hint: '' },
                { val: addr.suburb, hint: '' }
            ].filter(function (c) { return c.val && String(c.val).trim() !== ''; });

            var bestId = '';
            var bestScore = 0;

            candidates.forEach(function (c, idx) {
                var raw = normText(c.val);
                var explicitKota = /\bKOTA\b/.test(raw) || /\bCITY\b/.test(raw);
                var explicitKab = /\bKABUPATEN\b/.test(raw) || /\bKAB\b/.test(raw) || /\bREGENCY\b/.test(raw);
                var core = stripRegionPrefix(raw);
                if (REGENCY_ALIASES[core]) core = REGENCY_ALIASES[core];
                if (!core) return;

                list.forEach(function (r) {
                    var rFull = normText(r.name);
                    var rCore = stripRegionPrefix(rFull);
                    var rIsKota = rFull.indexOf('KOTA ') === 0;
                    var rIsKab = rFull.indexOf('KABUPATEN ') === 0;
                    var score = 0;

                    if (rFull === raw) {
                        score = 120;
                    } else if (rCore === core) {
                        score = 90;
                        if (explicitKota && rIsKota) score += 25;
                        else if (explicitKab && rIsKab) score += 25;
                        else if (!explicitKota && !explicitKab && c.hint === 'KOTA' && rIsKota) score += 15;
                        else if (!explicitKota && !explicitKab && c.hint === 'KABUPATEN' && rIsKab) score += 15;
                    } else if (rCore.indexOf(core) !== -1 || core.indexOf(rCore) !== -1) {
                        score = 45 - Math.min(20, Math.abs(rCore.length - core.length));
                    }

                    if (score > 0) {
                        score -= idx * 2;
                        if (score > bestScore) {
                            bestScore = score;
                            bestId = String(r.id);
                        }
                    }
                });
            });

            return bestId;
        }

        function buildFullAddress(data) {
            var addr = (data && data.address) ? data.address : {};
            var roadPart = [addr.road || addr.pedestrian || addr.footway || addr.residential, addr.house_number]
                .filter(Boolean)
                .join(' No. ');
            var parts = [
                roadPart,
                addr.neighbourhood || addr.hamlet,
                addr.village || addr.suburb || addr.quarter,
                addr.city_district || addr.district,
                addr.city || addr.town || addr.county || addr.municipality,
                addr.state,
                addr.postcode
            ].filter(Boolean);

            var unique = [];
            var seen = {};
            parts.forEach(function (p) {
                var clean = String(p).trim();
                var key = clean.toLowerCase();
                if (clean && !seen[key]) {
                    seen[key] = true;
                    unique.push(clean);
                }
            });

            var result = unique.length >= 2 ? unique.join(', ') : String((data && data.display_name) || '');
            return result.slice(0, 500);
        }

        document.addEventListener('DOMContentLoaded', function () {
            filterRegencies(oldRegency);
            var mapEl = document.getElementById('project-create-map');
            if (!mapEl || typeof L === 'undefined') {
                if (mapEl) mapEl.innerHTML = '<div class="card-empty" style="padding:3rem 1rem;">Peta lokasi sementara tidak dapat dimuat; Anda tetap bisa mengisi koordinat secara manual.</div>';
                return;
            }

            var latIn = document.getElementById('latitude');
            var lngIn = document.getElementById('longitude');
            var provSel = document.getElementById('province_id');
            var regSel = document.getElementById('regency_id');
            var addrIn = document.getElementById('address');
            var statusEl = document.getElementById('map-geocode-status');

            var lat = parseFloat(latIn.value) || <?= (float) config('map.default_lat', -6.9175) ?>;
            var lng = parseFloat(lngIn.value) || <?= (float) config('map.default_lng', 107.6191) ?>;
            var map = L.map('project-create-map').setView([lat, lng], 12);
            L.tileLayer(<?= json_encode((string) config('map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')) ?>, { attribution: '&copy; OpenStreetMap' }).addTo(map);
            var marker = L.marker([lat, lng], { draggable: true }).addTo(map);

            var geocodeSeq = 0;
            var activeController = null;

            async function reverseGeocode(la, ln) {
                var seq = ++geocodeSeq;
                if (activeController && typeof activeController.abort === 'function') {
                    activeController.abort();
                }
                activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;

                if (statusEl) statusEl.textContent = 'Mengambil alamat otomatis dari koordinat peta...';

                try {
                    var url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat='
                        + encodeURIComponent(la.toFixed(7))
                        + '&lon=' + encodeURIComponent(ln.toFixed(7))
                        + '&zoom=18&addressdetails=1&accept-language=id';
                    var resp = await fetch(url, {
                        headers: { 'Accept': 'application/json' },
                        signal: activeController ? activeController.signal : undefined
                    });
                    if (!resp.ok) throw new Error('HTTP ' + resp.status);
                    var data = await resp.json();
                    if (seq !== geocodeSeq) return;

                    var addr = (data && data.address) ? data.address : {};
                    var fullAddress = buildFullAddress(data);
                    if (fullAddress && addrIn) {
                        addrIn.value = fullAddress;
                    }

                    var matchedProvId = matchProvinceId(addr);
                    var matchedRegId = '';
                    if (matchedProvId && provSel) {
                        provSel.value = matchedProvId;
                        matchedRegId = matchRegencyId(matchedProvId, addr);
                        filterRegencies(matchedRegId);
                        if (matchedRegId && regSel) {
                            regSel.value = matchedRegId;
                        }
                    }

                    if (statusEl) {
                        if (fullAddress) {
                            statusEl.textContent = matchedRegId
                                ? 'Provinsi, Kabupaten/Kota, dan Alamat otomatis terisi dari titik peta.'
                                : 'Alamat terisi dari peta. Silakan pastikan Provinsi & Kabupaten/Kota sudah sesuai.';
                        } else {
                            statusEl.textContent = 'Koordinat tersimpan, namun detail alamat tidak ditemukan. Silakan isi manual.';
                        }
                    }
                } catch (err) {
                    if (err && err.name === 'AbortError') return;
                    if (statusEl) {
                        statusEl.textContent = 'Koordinat tersimpan, namun gagal mengambil alamat otomatis. Silakan lengkapi kolom alamat secara manual.';
                    }
                }
            }

            function setPos(la, ln, shouldGeocode) {
                latIn.value = la.toFixed(7);
                lngIn.value = ln.toFixed(7);
                marker.setLatLng([la, ln]);
                if (shouldGeocode !== false) {
                    reverseGeocode(la, ln);
                }
            }

            map.on('click', function (e) { setPos(e.latlng.lat, e.latlng.lng, true); });
            marker.on('click', function () { var p = marker.getLatLng(); setPos(p.lat, p.lng, true); });
            marker.on('dragend', function () { var p = marker.getLatLng(); setPos(p.lat, p.lng, true); });

            function syncManualCoords() {
                var la = parseFloat(latIn.value), ln = parseFloat(lngIn.value);
                if (!isNaN(la) && !isNaN(ln) && la >= -90 && la <= 90 && ln >= -180 && ln <= 180) {
                    map.panTo([la, ln]);
                    setPos(la, ln, true);
                }
            }
            latIn.addEventListener('change', syncManualCoords);
            lngIn.addEventListener('change', syncManualCoords);
        });
    })();
</script>
<?php View::endPush(); ?>
