<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Bursa Open Tender');
View::startPush('head');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<?php
View::endPush();
View::startSection('content');
?>
<div class="page-head">
    <div>
        <h2>Bursa Open Tender Konstruksi</h2>
        <p>Jelajahi proyek konstruksi terbuka, ajukan pertanyaan Aanwijzing, dan kirim penawaran RAB tertutup</p>
    </div>
    <?php if (auth_check() && auth_user()['role'] === 'client'): ?>
        <a href="<?= e(route('klien.projects.create')) ?>" class="btn btn-primary btn-sm">+ Buat Tender Baru</a>
    <?php endif; ?>
</div>

<form method="GET" action="<?= e(route('public.tenders.index')) ?>" class="filter-bar">
    <input name="q" type="search" class="input" value="<?= e($q) ?>" placeholder="Judul, nomor tender, kota...">
    <select name="specialization_id" class="select">
        <option value="">Semua Spesialisasi</option>
        <?php foreach ($specializations as $sp): ?>
            <option value="<?= (int) $sp['id'] ?>" <?= (string) $specId === (string) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="province_id" class="select">
        <option value="">Semua Provinsi</option>
        <?php foreach ($provinces as $pr): ?>
            <option value="<?= e($pr['id']) ?>" <?= $provId === (string) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-outline btn-sm">Reset</a>
</form>

<div id="tender-catalog-map" class="map-box" style="margin-bottom:1.25rem;"></div>

<?php if (empty($tenders)): ?>
    <div class="card card-empty">Tidak ada tender terbuka yang sesuai filter Anda saat ini.</div>
<?php else: ?>
    <div class="grid-3">
        <?php foreach ($tenders as $t): ?>
            <div class="card card-body" style="display:flex;flex-direction:column;gap:.55rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;">
                    <span class="mono small muted"><?= e($t['tender_number']) ?></span>
                    <?= status_badge((string) $t['status'], 'tender') ?>
                </div>
                <h3 style="font-size:15.5px;margin:0;"><?= e($t['title']) ?></h3>
                <div class="small muted">
                    <?= e($t['specialization_name'] ?? 'Konstruksi') ?> &middot; <?= e($t['regency_name'] ?? $t['province_name'] ?? '-') ?>
                </div>
                <p class="small muted" style="margin:0;"><?= e(str_limit((string) $t['description'], 110)) ?></p>
                <div style="margin-top:auto;padding-top:.65rem;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
                    <div>
                        <div class="small muted">Pagu Anggaran</div>
                        <strong style="color:var(--brand);"><?= e(rupiah($t['budget_ceiling'])) ?></strong>
                    </div>
                    <div style="text-align:right;">
                        <div class="small muted">Deadline <?= e(tgl($t['bid_deadline'])) ?></div>
                        <div class="small"><?= (int) $t['bids_total'] ?> penawaran</div>
                    </div>
                </div>
                <a href="<?= e(route('public.tenders.show', $t['id'])) ?>" class="btn btn-outline btn-sm" style="width:100%;justify-content:center;margin-top:.35rem;">Lihat Detail &amp; Ajukan Penawaran</a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var mapEl = document.getElementById('tender-catalog-map');
    if (!mapEl || typeof L === 'undefined') {
        if (mapEl) mapEl.innerHTML = '<div class="card-empty" style="padding:3rem 1rem;">Peta lokasi sementara tidak dapat dimuat.</div>';
        return;
    }
    var map = L.map('tender-catalog-map').setView([<?= (float) config('map.default_lat', -6.9175) ?>, <?= (float) config('map.default_lng', 107.6191) ?>], 6);
    L.tileLayer(<?= json_encode((string) config('map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')) ?>, { attribution: '&copy; OpenStreetMap' }).addTo(map);
    var markers = <?= json_encode(array_values(array_filter(array_map(static fn (array $t): ?array => ($t['latitude'] && $t['longitude']) ? [
        'lat' => (float) $t['latitude'], 'lng' => (float) $t['longitude'],
        'title' => (string) $t['title'], 'budget' => rupiah($t['budget_ceiling']), 'url' => route('public.tenders.show', $t['id'])
    ] : null, $tenders))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    if (markers.length > 0) {
        var bounds = [];
        markers.forEach(function (m) {
            var wrap = document.createElement('div');
            var strong = document.createElement('strong');
            strong.textContent = m.title;
            var budgetSpan = document.createElement('span');
            budgetSpan.textContent = m.budget;
            var link = document.createElement('a');
            link.href = m.url;
            link.textContent = 'Buka Tender \u2192';
            wrap.appendChild(strong);
            wrap.appendChild(document.createElement('br'));
            wrap.appendChild(budgetSpan);
            wrap.appendChild(document.createElement('br'));
            wrap.appendChild(link);
            L.marker([m.lat, m.lng]).addTo(map).bindPopup(wrap);
            bounds.push([m.lat, m.lng]);
        });
        map.fitBounds(bounds, { padding: [30, 30], maxZoom: 12 });
    }
});
</script>
<?php View::endPush(); ?>
