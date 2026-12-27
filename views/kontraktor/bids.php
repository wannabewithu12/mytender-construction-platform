<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Penawaran Saya');
View::startSection('page-title', 'Daftar Penawaran Tender (Sealed Bid)');
View::startSection('page-subtitle', 'Pantau seluruh penawaran yang telah Anda ajukan ke Pemilik Proyek');
View::startSection('page-actions');
?>
<a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-primary btn-sm">Jelajahi Bursa Tender</a>
<?php
View::endSection();
View::startSection('content');
?>
<div class="card">
    <div class="card-header">
        <div><h3>Riwayat Penawaran (<?= count($bids) ?>)</h3><p class="small muted">Penawaran dapat ditarik selama tender masih berstatus Dibuka</p></div>
    </div>
    <?php if (empty($bids)): ?>
        <div class="card-empty">Anda belum pernah mengajukan penawaran tender. Buka <a href="<?= e(route('public.tenders.index')) ?>">Bursa Tender</a> untuk melihat proyek yang tersedia.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Nomor &amp; Proyek</th>
                        <th class="right">Penawaran Anda</th>
                        <th>Durasi &amp; Garansi</th>
                        <th>Batas Tender</th>
                        <th>Status</th>
                        <th class="right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bids as $b): ?>
                        <tr>
                            <td>
                                <div class="cell-title"><a href="<?= e(route('public.tenders.show', $b['tender_id'])) ?>"><?= e($b['project_title']) ?></a></div>
                                <div class="cell-sub mono"><?= e($b['bid_number']) ?> &middot; <?= e($b['tender_number']) ?></div>
                            </td>
                            <td class="right num" data-label="Penawaran">
                                <strong><?= e(rupiah($b['offered_price'])) ?></strong>
                                <div class="cell-sub">Pagu: <?= e(rupiah_short($b['budget_ceiling'])) ?></div>
                            </td>
                            <td class="small" data-label="Durasi"><?= (int) $b['duration_days'] ?> hari<div class="cell-sub">Retensi <?= (int) $b['warranty_days'] ?> hari</div></td>
                            <td class="small" data-label="Batas Tender"><?= e(tgl($b['bid_deadline'])) ?></td>
                            <td data-label="Status">
                                <?= status_badge((string) $b['status'], 'bid') ?>
                                <?php if (!empty($b['contract_number'])): ?>
                                    <div class="cell-sub mono"><?= e($b['contract_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="right" data-label="Aksi">
                                <div class="inline-actions inline-actions--end">
                                    <?php if (!empty($b['contract_number'])): ?>
                                        <a href="<?= e(route('projects.room', $b['project_code'])) ?>" class="btn btn-primary btn-sm">Ruang Proyek</a>
                                    <?php else: ?>
                                        <a href="<?= e(route('public.tenders.show', $b['tender_id'])) ?>" class="btn btn-outline btn-sm">Detail Tender</a>
                                    <?php endif; ?>
                                    <?php if ($b['status'] === 'submitted' && $b['tender_status'] === 'published' && strtotime((string) $b['bid_deadline']) > time()): ?>
                                        <form method="POST" action="<?= e(route('kontraktor.bids.withdraw', $b['id'])) ?>" onsubmit="return confirm('Tarik penawaran ini?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-outline-rose btn-sm">Tarik</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
