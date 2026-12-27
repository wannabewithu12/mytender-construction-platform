<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', (string) $tender['title']);
View::startPush('head');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<?php
View::endPush();
View::startSection('content');
?>
<div class="page-head">
    <div>
        <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.35rem;">
            <span class="mono small muted"><?= e($tender['tender_number']) ?></span>
            <?= status_badge((string) $tender['status'], 'tender') ?>
            <span class="badge badge-navy"><?= e($tender['specialization_name'] ?? 'Konstruksi') ?></span>
        </div>
        <h2><?= e($tender['title']) ?></h2>
        <p>Klien: <?= e($tender['client_name']) ?> &middot; <?= e($tender['regency_name'] ?? '-') ?>, <?= e($tender['province_name'] ?? '-') ?> &middot; <?= (int) $bidsCount ?> penawaran masuk</p>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
        <?php if ($isOwner): ?>
            <a href="<?= e(route('klien.tenders.compare', $tender['id'])) ?>" class="btn btn-primary btn-sm">Komparasi Penawaran (<?= (int) $bidsCount ?>)</a>
        <?php endif; ?>
        <a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-outline btn-sm">&larr; Bursa Tender</a>
    </div>
</div>

<div class="grid-main">
    <div class="stack">
        <div class="card card-body">
            <div class="grid-3" style="margin-bottom:1rem;padding-bottom:1rem;border-bottom:1px solid var(--border);">
                <div>
                    <div class="small muted">Pagu Anggaran (HPS)</div>
                    <strong style="font-size:1.15rem;color:var(--brand);"><?= e(rupiah($tender['budget_ceiling'])) ?></strong>
                </div>
                <div>
                    <div class="small muted">Target Durasi</div>
                    <strong><?= (int) $tender['expected_duration_days'] ?> hari</strong>
                </div>
                <div>
                    <div class="small muted">Batas Penawaran</div>
                    <strong><?= e(tgl($tender['bid_deadline'], true)) ?></strong>
                </div>
            </div>
            <h3 style="font-size:15px;margin-bottom:.5rem;">Deskripsi &amp; Spesifikasi Proyek</h3>
            <p style="white-space:pre-line;line-height:1.65;"><?= e($tender['description']) ?></p>
            <div class="grid-3" style="margin-top:1rem;font-size:13px;">
                <div><span class="muted">Jenis Bangunan:</span><br><strong><?= e(ucwords(str_replace('_', ' ', (string) $tender['building_type']))) ?></strong></div>
                <div><span class="muted">Jumlah Lantai / Kelas:</span><br><strong><?= (int) $tender['floors'] ?> lantai &middot; <?= e(ucfirst((string) $tender['material_class'])) ?></strong></div>
                <div><span class="muted">Luas Bangunan / Tanah:</span><br><strong><?= e($tender['building_area_m2'] ?: '-') ?> m&sup2; / <?= e($tender['land_area_m2'] ?: '-') ?> m&sup2;</strong></div>
            </div>
            <?php if (!empty($tender['requirements'])): ?>
                <div style="margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border);">
                    <h4 style="font-size:14px;margin-bottom:.35rem;">Syarat Kualifikasi Khusus</h4>
                    <p class="small muted" style="white-space:pre-line;margin:0;"><?= e($tender['requirements']) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($tender['latitude'] && $tender['longitude']): ?>
            <div class="card card-body">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.65rem;">
                    <h3 style="font-size:15px;margin:0;">Lokasi Proyek</h3>
                    <span class="mono small muted"><?= e($tender['latitude']) ?>, <?= e($tender['longitude']) ?></span>
                </div>
                <div id="tender-detail-map" class="map-box" style="height:240px;"></div>
                <p class="small muted" style="margin:.6rem 0 0;"><?= e($tender['address']) ?></p>
            </div>
        <?php endif; ?>

        <div class="card card-body" id="aanwijzing">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.85rem;">
                <div>
                    <h3 style="font-size:15px;margin:0;">Aanwijzing Online (Tanya Jawab Teknis)</h3>
                    <p class="small muted" style="margin:0;">Klarifikasi publik sebelum batas waktu penawaran</p>
                </div>
                <span class="badge badge-navy"><?= count($questions) ?> Pertanyaan</span>
            </div>

            <?php if (empty($questions)): ?>
                <p class="small muted">Belum ada pertanyaan Aanwijzing.</p>
            <?php else: ?>
                <div class="stack" style="gap:.75rem;margin-bottom:1rem;">
                    <?php foreach ($questions as $q): ?>
                        <div style="padding:.8rem;border:1px solid var(--border);border-radius:10px;">
                            <div class="small muted"><strong><?= e($q['asker_name']) ?></strong> &middot; <?= e(tgl($q['created_at'], true)) ?></div>
                            <p style="margin:.35rem 0;"><?= e($q['question']) ?></p>
                            <?php if (!empty($q['answer'])): ?>
                                <div style="margin-top:.5rem;padding:.6rem .8rem;background:rgba(16,185,129,.08);border-left:3px solid var(--emerald);border-radius:6px;">
                                    <div class="small" style="color:var(--emerald);font-weight:700;">Jawaban Klien (<?= e($q['answerer_name'] ?? 'Pemilik Proyek') ?>)</div>
                                    <div class="small" style="margin-top:.2rem;"><?= e($q['answer']) ?></div>
                                </div>
                            <?php elseif ($isOwner || $isAdmin): ?>
                                <form method="POST" action="<?= e(route('public.tenders.answer', [$tender['id'], $q['id']])) ?>" class="inline-actions" style="margin-top:.5rem;">
                                    <?= csrf_field() ?>
                                    <input name="answer" type="text" class="input input-sm" placeholder="Tulis jawaban teknis publik..." required style="flex:1;min-width:180px;">
                                    <button type="submit" class="btn btn-primary btn-sm">Jawab</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (auth_check() && !empty($isAanwijzingOpen)): ?>
                <form method="POST" action="<?= e(route('public.tenders.ask', $tender['id'])) ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label>Ajukan Pertanyaan Teknis</label>
                        <textarea name="question" class="textarea <?= has_error('question') ? 'is-invalid' : '' ?>" style="min-height:70px;" placeholder="Tanyakan detail spesifikasi material, kondisi lahan, atau jadwal pelaksanaan..." required><?= e(old('question')) ?></textarea>
                        <?php if ($err = error_msg('question')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-outline btn-sm">Kirim Pertanyaan</button>
                </form>
            <?php elseif (auth_check() && in_array($tender['status'], ['published', 'evaluation'], true)): ?>
                <p class="small muted">Masa tanya-jawab Aanwijzing untuk tender ini telah ditutup.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="stack">
        <div class="card card-body">
            <h3 style="font-size:15.5px;margin-bottom:.75rem;">Ajukan Penawaran (Sealed Bid)</h3>
            <?php if (!auth_check()): ?>
                <p class="small muted" style="margin-bottom:.85rem;">Masuk sebagai <strong>Kontraktor Terverifikasi</strong> untuk mengirim penawaran pada tender ini.</p>
                <a href="<?= e(route('login')) ?>" class="btn btn-primary btn-sm btn-block">Masuk sebagai Kontraktor</a>
            <?php elseif ($isOwner): ?>
                <p class="small muted" style="margin-bottom:.85rem;">Anda adalah pemilik proyek ini. Tinjau seluruh penawaran kontraktor pada halaman komparasi.</p>
                <a href="<?= e(route('klien.tenders.compare', $tender['id'])) ?>" class="btn btn-primary btn-sm btn-block">Buka Komparasi Penawaran</a>
            <?php elseif (!$contractorProfile): ?>
                <p class="small muted">Hanya akun Kontraktor Terverifikasi yang dapat mengirim penawaran.</p>
            <?php elseif ($contractorProfile['verification_status'] !== 'verified'): ?>
                <div class="alert alert-warning" style="margin-bottom:.85rem;">
                    <div>Akun kontraktor Anda belum berstatus <strong>Terverifikasi</strong> (status: <?= e($contractorProfile['verification_status']) ?>). Lengkapi dokumen legalitas terlebih dahulu.</div>
                </div>
                <a href="<?= e(route('kontraktor.profile.edit')) ?>" class="btn btn-primary btn-sm btn-block">Lengkapi Profil &amp; Legalitas</a>
            <?php elseif ($myBid && $myBid['status'] !== 'withdrawn'): ?>
                <div class="alert alert-success" style="margin-bottom:.85rem;">
                    <div>Anda sudah mengirim penawaran <strong><?= e($myBid['bid_number']) ?></strong> sebesar <strong><?= e(rupiah($myBid['offered_price'])) ?></strong>.</div>
                </div>
                <a href="<?= e(route('kontraktor.bids.index')) ?>" class="btn btn-outline btn-sm btn-block">Kelola Penawaran Saya</a>
            <?php elseif (!$isOpen): ?>
                <p class="small muted">Penerimaan penawaran untuk tender ini sudah ditutup.</p>
            <?php else: ?>
                <form method="POST" action="<?= e(route('kontraktor.tenders.bid', $tender['id'])) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="offered_price">Harga Penawaran (Rp)</label>
                        <input id="offered_price" name="offered_price" type="text" inputmode="numeric" data-rupiah class="input <?= has_error('offered_price') ? 'is-invalid' : '' ?>" value="<?= e(old('offered_price', (string) (int) $tender['budget_ceiling'])) ?>" placeholder="Contoh: 350.000.000" required>
                        <?php if ($err = error_msg('offered_price')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <label for="duration_days">Durasi (Hari)</label>
                            <input id="duration_days" name="duration_days" type="number" min="7" max="1095" class="input <?= has_error('duration_days') ? 'is-invalid' : '' ?>" value="<?= e(old('duration_days', (string) ($tender['expected_duration_days'] ?: 90))) ?>" required>
                            <?php if ($err = error_msg('duration_days')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="warranty_days">Garansi (Hari)</label>
                            <input id="warranty_days" name="warranty_days" type="number" min="0" max="365" class="input <?= has_error('warranty_days') ? 'is-invalid' : '' ?>" value="<?= e(old('warranty_days', '90')) ?>" required>
                            <?php if ($err = error_msg('warranty_days')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="field">
                        <label for="proposal_summary">Ringkasan Metode Kerja &amp; Proposal</label>
                        <textarea id="proposal_summary" name="proposal_summary" class="textarea <?= has_error('proposal_summary') ? 'is-invalid' : '' ?>" style="min-height:95px;" placeholder="Jelaskan metode pelaksanaan, material utama, dan jadwal kerja..." required><?= e(old('proposal_summary')) ?></textarea>
                        <?php if ($err = error_msg('proposal_summary')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="rab_file">Lampiran File RAB (PDF/XLSX, opsional)</label>
                        <input id="rab_file" name="rab_file" type="file" accept=".pdf,.xlsx,.xls" class="input">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Kirim Penawaran</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php View::endSection(); ?>

<?php if ($tender['latitude'] && $tender['longitude']): ?>
    <?php View::startPush('scripts'); ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var mapEl = document.getElementById('tender-detail-map');
        if (!mapEl || typeof L === 'undefined') {
            if (mapEl) mapEl.innerHTML = '<div class="card-empty" style="padding:3rem 1rem;">Peta lokasi sementara tidak dapat dimuat.</div>';
            return;
        }
        var lat = <?= (float) $tender['latitude'] ?>, lng = <?= (float) $tender['longitude'] ?>;
        var map = L.map('tender-detail-map').setView([lat, lng], 14);
        L.tileLayer(<?= json_encode((string) config('map.tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png')) ?>, { attribution: '&copy; OpenStreetMap' }).addTo(map);
        var popupEl = document.createElement('strong');
        popupEl.textContent = <?= json_encode((string) $tender['title'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
        L.marker([lat, lng]).addTo(map).bindPopup(popupEl).openPopup();
    });
    </script>
    <?php View::endPush(); ?>
<?php endif; ?>
