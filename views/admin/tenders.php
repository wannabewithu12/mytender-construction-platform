<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Moderasi Tender');
View::startSection('page-title', 'Moderasi & Persetujuan Tender');
View::startSection('page-subtitle', 'Tinjau draf proyek klien sebelum dipublikasikan ke Bursa Tender terbuka');
View::startSection('content');
?>
<nav class="tabs" aria-label="Filter status tender">
    <a href="<?= e(route('admin.tenders.index', ['status' => 'all'])) ?>" class="tab<?= $status === 'all' ? ' active' : '' ?>">Semua</a>
    <a href="<?= e(route('admin.tenders.index', ['status' => 'draft'])) ?>" class="tab<?= $status === 'draft' ? ' active' : '' ?>">Menunggu Persetujuan (<?= (int) $counts['draft'] ?>)</a>
    <a href="<?= e(route('admin.tenders.index', ['status' => 'published'])) ?>" class="tab<?= $status === 'published' ? ' active' : '' ?>">Dipublikasikan (<?= (int) $counts['published'] ?>)</a>
    <a href="<?= e(route('admin.tenders.index', ['status' => 'awarded'])) ?>" class="tab<?= $status === 'awarded' ? ' active' : '' ?>">Pemenang Ditetapkan (<?= (int) $counts['awarded'] ?>)</a>
    <a href="<?= e(route('admin.tenders.index', ['status' => 'failed'])) ?>" class="tab<?= $status === 'failed' ? ' active' : '' ?>">Gagal / 0 Bid (<?= (int) ($counts['failed'] ?? 0) ?>)</a>
    <a href="<?= e(route('admin.tenders.index', ['status' => 'cancelled'])) ?>" class="tab<?= $status === 'cancelled' ? ' active' : '' ?>">Ditolak / Batal (<?= (int) $counts['cancelled'] ?>)</a>
</nav>

<div class="card">
    <div class="card-header"><h3>Daftar Pengajuan Tender (<?= count($tenders) ?>)</h3></div>
    <?php if (empty($tenders)): ?>
        <div class="card-empty">Tidak ada tender pada filter status ini.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Proyek &amp; Klien</th>
                        <th>Spesialisasi &amp; Lokasi</th>
                        <th class="right">Pagu Anggaran</th>
                        <th>Status</th>
                        <th class="right">Aksi Moderasi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tenders as $t): ?>
                        <tr>
                            <td style="max-width:340px;">
                                <div class="cell-title"><a href="<?= e(route('public.tenders.show', $t['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= e($t['title']) ?></a></div>
                                <div class="cell-sub mono"><?= e($t['tender_number']) ?> &middot; Klien: <?= e($t['client_name']) ?></div>
                                <div class="cell-sub"><?= e(mb_strimwidth((string) ($t['description'] ?? ''), 0, 110, '...')) ?></div>
                            </td>
                            <td class="small" data-label="Lokasi">
                                <?= e($t['specialization_name'] ?: '-') ?>
                                <div class="cell-sub"><?= e($t['regency_name'] ?: '-') ?> &middot; <?= (int) $t['bids_total'] ?> penawaran</div>
                            </td>
                            <td class="right num" data-label="Pagu"><strong><?= e(rupiah($t['budget_ceiling'])) ?></strong><div class="cell-sub">Batas: <?= e(tgl($t['bid_deadline'])) ?></div></td>
                            <td data-label="Status"><?= status_badge((string) $t['status'], 'tender') ?></td>
                            <td class="right" data-label="Aksi" style="min-width:220px;">
                                <?php if ($t['status'] === 'draft'): ?>
                                    <div style="display:inline-flex;flex-direction:column;gap:.45rem;width:100%;max-width:230px;">
                                        <form method="POST" action="<?= e(route('admin.tenders.approve', $t['id'])) ?>" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm btn-block">Setujui &amp; Publikasikan</button>
                                        </form>
                                        <form method="POST" action="<?= e(route('admin.tenders.reject', $t['id'])) ?>" style="display:flex;gap:.35rem;margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="text" name="reason" class="input input-sm" placeholder="Alasan penolakan..." required minlength="5">
                                            <button type="submit" class="btn btn-outline-rose btn-sm">Tolak</button>
                                        </form>
                                    </div>
                                <?php elseif (!empty($t['contract_id'])): ?>
                                    <a href="<?= e(route('projects.room', $t['project_code'])) ?>" class="btn btn-outline btn-sm">Lihat Ruang Proyek</a>
                                <?php elseif ($t['status'] !== 'cancelled'): ?>
                                    <div class="inline-actions inline-actions--end">
                                        <a href="<?= e(route('public.tenders.show', $t['id'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Lihat</a>
                                        <form method="POST" action="<?= e(route('admin.tenders.destroy', $t['id'])) ?>" onsubmit="return confirm('Hapus tender ini karena melanggar ketentuan?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <?= method_field('DELETE') ?>
                                            <button type="submit" class="btn btn-outline-rose btn-sm">Hapus</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="small muted">Dibatalkan / Ditolak</span>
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
