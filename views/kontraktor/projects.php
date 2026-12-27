<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Proyek & Direct Booking');
View::startSection('page-title', 'Kontrak Proyek & Direct Booking Masuk');
View::startSection('page-subtitle', 'Kelola proyek terkontrak dan tanggapi permintaan Direct Booking / survei lokasi dari klien');
View::startSection('content');
?>
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
        <div><h3>Kontrak SPK Aktif &amp; Selesai (<?= count($contracts) ?>)</h3><p class="small muted">Masuk ke Ruang Proyek untuk tanda tangan SPK, unggah laporan progres, addendum, dan chat</p></div>
    </div>
    <?php if (empty($contracts)): ?>
        <div class="card-empty">Belum ada kontrak SPK. Menangkan Open Tender atau setujui Direct Booking untuk memulai proyek.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Kontrak &amp; Proyek</th><th>Pemilik Proyek</th><th class="right">Nilai Kontrak</th><th>Progres</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($contracts as $c): ?>
                        <tr>
                            <td><div class="cell-title"><?= e($c['project_title']) ?></div><div class="cell-sub mono"><?= e($c['contract_number']) ?> &middot; <?= e($c['project_code']) ?></div></td>
                            <td class="small" data-label="Pemilik Proyek"><?= e($c['client_name']) ?></td>
                            <td class="right num" data-label="Nilai"><strong><?= e(rupiah($c['current_value'])) ?></strong></td>
                            <td style="min-width:120px;" data-label="Progres">
                                <div class="small" style="font-weight:700;margin-bottom:4px;"><?= number_format((float) $c['overall_progress'], 0) ?>%</div>
                                <div class="progress"><span style="width:<?= min(100, max(0, (float) $c['overall_progress'])) ?>%;"></span></div>
                            </td>
                            <td data-label="Status"><?= status_badge((string) $c['status'], 'contract') ?></td>
                            <td class="right" data-label="Aksi"><a href="<?= e(route('projects.room', $c['project_code'])) ?>" class="btn btn-primary btn-sm">Ruang Proyek</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <div><h3>Permintaan Direct Booking Masuk (<?= count($bookings) ?>)</h3><p class="small muted">Catat hasil survei lokasi dan kirim quotation harga &amp; durasi kepada klien</p></div>
    </div>
    <?php if (empty($bookings)): ?>
        <div class="card-empty">Belum ada permintaan Direct Booking masuk.</div>
    <?php else: ?>
        <div class="card-body" style="display:flex;flex-direction:column;gap:1rem;">
            <?php foreach ($bookings as $bk): ?>
                <?php $canQuote = in_array((string) $bk['status'], ['requested', 'survey_scheduled', 'surveyed', 'quoted'], true); ?>
                <div style="border:1px solid var(--border);border-radius:12px;padding:1rem;background:var(--surface-2);">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;margin-bottom:.75rem;">
                        <div>
                            <div style="font-weight:700;font-size:1rem;"><?= e($bk['project_title']) ?></div>
                            <div class="small muted mono"><?= e($bk['booking_number']) ?> &middot; Klien: <?= e($bk['client_name']) ?> <?= $bk['client_phone'] ? '(' . e($bk['client_phone']) . ')' : '' ?></div>
                            <div class="small muted">Alamat: <?= e($bk['address'] ?: '-') ?> &middot; Estimasi Klien: <strong><?= e(rupiah($bk['budget_ceiling'])) ?></strong></div>
                            <?php if (!empty($bk['scheduled_at'])): ?>
                                <div class="small" style="margin-top:.25rem;">Jadwal Survei: <strong><?= e(tgl($bk['scheduled_at'], true)) ?></strong> (<?= e($bk['survey_status'] ?? 'proposed') ?><?= $bk['measured_area_m2'] ? ' · Luas terukur ' . e($bk['measured_area_m2']) . ' m²' : '' ?>)</div>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            <?= status_badge((string) $bk['status'], 'booking') ?>
                            <?php if (!empty($bk['contract_number'])): ?>
                                <a href="<?= e(route('projects.room', $bk['project_code'])) ?>" class="btn btn-primary btn-sm">Ruang Proyek</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($bk['site_visit_id']) && ($bk['survey_status'] ?? '') !== 'completed' && in_array($bk['status'], ['requested', 'survey_scheduled'], true)): ?>
                        <form method="POST" action="<?= e(route('kontraktor.bookings.site_visit', $bk['id'])) ?>" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:.75rem;padding:.75rem;border:1px dashed var(--border);border-radius:8px;background:var(--surface);">
                            <?= csrf_field() ?>
                            <div class="field" style="flex:0 0 150px;margin:0;">
                                <label class="label">Luas Terukur (m²)</label>
                                <input type="number" step="0.1" name="measured_area_m2" class="input input-sm" placeholder="120">
                            </div>
                            <div class="field" style="flex:1;min-width:200px;margin:0;">
                                <label class="label">Catatan Hasil Survei</label>
                                <input type="text" name="result_notes" class="input input-sm" placeholder="Kondisi tanah baik, akses material truk engkel...">
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm">Tandai Survei Selesai</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($canQuote): ?>
                        <form method="POST" action="<?= e(route('kontraktor.bookings.quote', $bk['id'])) ?>" class="quote-grid">
                            <?= csrf_field() ?>
                            <div class="field" style="margin:0;">
                                <label class="label">Harga Penawaran (Rp) *</label>
                                <input type="text" inputmode="numeric" data-rupiah name="quoted_price" class="input" required placeholder="Contoh: 150.000.000" value="<?= e($bk['quoted_price'] ? number_format((float) $bk['quoted_price'], 0, ',', '.') : '') ?>">
                            </div>
                            <div class="field" style="margin:0;">
                                <label class="label">Durasi (Hari) *</label>
                                <input type="number" name="quoted_duration_days" class="input" min="7" max="1095" required value="<?= e((string) ($bk['quoted_duration_days'] ?: 90)) ?>">
                            </div>
                            <div class="field" style="margin:0;">
                                <label class="label">Catatan Penawaran</label>
                                <input type="text" name="quotation_notes" class="input" placeholder="Spesifikasi & garansi..." value="<?= e($bk['quotation_notes'] ?? '') ?>">
                            </div>
                            <button type="submit" class="btn btn-primary"><?= $bk['status'] === 'quoted' ? 'Perbarui Quotation' : 'Kirim Quotation' ?></button>
                        </form>
                        <div style="margin-top:.6rem;text-align:right;">
                            <form method="POST" action="<?= e(route('kontraktor.bookings.decline', $bk['id'])) ?>" onsubmit="return confirm('Tolak permintaan Direct Booking ini?');" style="display:inline;">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-outline-rose btn-sm">Tolak Permintaan</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
