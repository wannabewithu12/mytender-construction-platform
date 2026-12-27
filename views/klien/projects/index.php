<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Proyek Saya');
View::startSection('page-title', 'Daftar Proyek Saya');
View::startSection('page-subtitle', 'Kelola seluruh proyek Open Tender, Direct Booking, dan Ruang Proyek terkontrak');
View::startSection('page-actions');
?>
<a href="<?= e(route('klien.projects.create')) ?>" class="btn btn-primary btn-sm">+ Buat Proyek / Tender</a>
<?php
View::endSection();
View::startSection('content');
?>
<div class="card">
    <?php if (empty($projects)): ?>
        <div class="card-empty">Anda belum memiliki proyek. Klik <strong>+ Buat Proyek / Tender</strong> untuk memulai.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek &amp; Kode</th><th>Spesialisasi &amp; Lokasi</th><th class="right">Nilai</th><th>Tahap</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($projects as $p): ?>
                        <tr>
                            <td><div class="cell-title"><?= e($p['title']) ?></div><div class="cell-sub mono"><?= e($p['code']) ?><?= $p['tender_number'] ? ' · ' . e($p['tender_number']) : '' ?></div></td>
                            <td class="small" data-label="Lokasi"><?= e($p['specialization_name'] ?? '-') ?><div class="cell-sub"><?= e($p['regency_name'] ?? '-') ?></div></td>
                            <td class="right num" data-label="Nilai"><strong><?= e(rupiah($p['current_value'] ?: $p['budget_ceiling'])) ?></strong></td>
                            <td data-label="Tahap">
                                <?= status_badge((string) $p['status'], 'project') ?>
                                <?php if ($p['tender_status']): ?><div style="margin-top:4px;"><?= status_badge((string) $p['tender_status'], 'tender') ?></div><?php endif; ?>
                                <?php if ($p['contract_status']): ?><div class="cell-sub">Progres <?= number_format((float) $p['overall_progress'], 0) ?>%</div><?php endif; ?>
                            </td>
                            <td class="right" data-label="Aksi">
                                <?php if ($p['contract_id']): ?>
                                    <a href="<?= e(route('projects.room', $p['code'])) ?>" class="btn btn-primary btn-sm">Ruang Proyek</a>
                                <?php elseif ($p['tender_id']): ?>
                                    <div style="display:inline-flex;gap:.4rem;flex-wrap:wrap;justify-content:flex-end;">
                                        <?php if ((int) $p['bids_count'] > 0): ?>
                                            <a href="<?= e(route('klien.tenders.compare', $p['tender_id'])) ?>" class="btn btn-primary btn-sm">Komparasi (<?= (int) $p['bids_count'] ?>)</a>
                                        <?php endif; ?>
                                        <a href="<?= e(route('public.tenders.show', $p['tender_id'])) ?>" class="btn btn-outline btn-sm">Detail</a>
                                    </div>
                                <?php else: ?>
                                    <a href="<?= e(route('klien.bookings.index')) ?>" class="btn btn-outline btn-sm">Direct Booking</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
