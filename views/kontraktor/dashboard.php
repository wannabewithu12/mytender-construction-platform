<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Dashboard Kontraktor');
View::startSection('page-title', 'Dashboard Kontraktor');
View::startSection('page-subtitle', ($profile['company_name'] ?? 'Perusahaan') . ' — pantau penawaran tender, Direct Booking, kontrak aktif, dan pencairan Escrow');
View::startSection('page-actions');
?>
<div class="inline-actions">
    <a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-primary btn-sm">Cari Bursa Tender</a>
    <a href="<?= e(route('kontraktor.portfolio.index')) ?>" class="btn btn-outline btn-sm">Portofolio &amp; Jasa</a>
    <a href="<?= e(route('kontraktor.profile.edit')) ?>" class="btn btn-outline btn-sm">Profil &amp; Legalitas</a>
</div>
<?php
View::endSection();
View::startSection('content');
$vStatus = (string) ($profile['verification_status'] ?? 'unverified');
?>
<?php if ($vStatus !== 'verified'): ?>
    <div class="alert <?= $vStatus === 'rejected' || $vStatus === 'suspended' ? 'alert-error' : 'alert-warning' ?>" style="margin-bottom:1.25rem;">
        <div>
            <strong>Status Verifikasi: <?= e(strtoupper($vStatus)) ?></strong><br>
            <?php if ($vStatus === 'pending'): ?>
                Dokumen legalitas Anda sedang ditinjau oleh Admin Verifikator MyTender. Anda akan menerima notifikasi begitu disetujui.
            <?php elseif ($vStatus === 'rejected'): ?>
                Pengajuan verifikasi ditolak. Catatan Admin: <?= e($profile['rejection_reason'] ?? '-') ?>. Silakan perbaiki dan unggah ulang dokumen legalitas Anda.
            <?php elseif ($vStatus === 'suspended'): ?>
                Akun kontraktor Anda sedang ditangguhkan sementara oleh Admin.
            <?php else: ?>
                Lengkapi data perusahaan, nomor rekening bank pencairan, dan unggah dokumen legalitas (NIB/SIUJK/SBU/NPWP) agar dapat mengajukan penawaran tender dan menerima Direct Booking (BR-01).
            <?php endif; ?>
        </div>
        <a href="<?= e(route('kontraktor.profile.edit')) ?>" class="btn btn-primary btn-sm alert-cta">Lengkapi Legalitas &rarr;</a>
    </div>
<?php endif; ?>

<section class="stats">
    <?= stat_card('Penawaran Aktif', (string) $stats['active_bids'], '↑ Tender sedang berjalan', 'blue', 'gavel', route('kontraktor.bids.index'), true) ?>
    <?= stat_card('Direct Booking Masuk', (string) $stats['incoming_bookings'], 'Menunggu survei / quotation', 'amber', 'calendar', route('kontraktor.projects.index')) ?>
    <?= stat_card('Kontrak SPK Berjalan', (string) $stats['active_contracts'], '↑ Proyek aktif & masa retensi', 'purple', 'hardhat', route('kontraktor.projects.index'), true) ?>
    <?= stat_card('Total Dana Diterima', rupiah_short($stats['total_received']), '↑ Retensi ditahan: ' . rupiah_short($stats['retention_held']), 'emerald', 'wallet', route('kontraktor.payments.index'), true) ?>
</section>

<?= dashboard_hero(
    __('ui.welcome.hero_title'),
    __('ui.dash.contractor_hero_sub'),
    __('ui.dash.contractor_cta'),
    route('public.tenders.index')
) ?>

<div class="grid-2" style="gap:1.25rem;align-items:start;">
    <div class="card">
        <div class="card-header">
            <div><h3>Kontrak Proyek Terbaru</h3><p class="small muted">Klik Ruang Proyek untuk laporan progres &amp; tanda tangan SPK</p></div>
            <a href="<?= e(route('kontraktor.projects.index')) ?>" class="btn btn-outline btn-sm">Semua</a>
        </div>
        <?php if (empty($contracts)): ?>
            <div class="card-empty">Belum ada kontrak SPK aktif. Ajukan penawaran pada Bursa Tender yang tersedia.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Proyek &amp; Klien</th><th class="right">Nilai</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($contracts as $c): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($c['project_title']) ?></div>
                                    <div class="cell-sub mono"><?= e($c['contract_number']) ?> &middot; <?= e($c['client_name']) ?></div>
                                </td>
                                <td class="right num" data-label="Nilai"><strong><?= e(rupiah_short($c['current_value'])) ?></strong><div class="cell-sub"><?= number_format((float) $c['overall_progress'], 0) ?>%</div></td>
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
            <div><h3>Penawaran Tender Terakhir</h3><p class="small muted">Status evaluasi penawaran tertutup (sealed bid)</p></div>
            <a href="<?= e(route('kontraktor.bids.index')) ?>" class="btn btn-outline btn-sm">Semua</a>
        </div>
        <?php if (empty($recentBids)): ?>
            <div class="card-empty">Anda belum mengirimkan penawaran tender.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tender &amp; Proyek</th><th class="right">Penawaran</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentBids as $b): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><a href="<?= e(route('public.tenders.show', $b['tender_id'])) ?>"><?= e($b['project_title']) ?></a></div>
                                    <div class="cell-sub mono"><?= e($b['bid_number']) ?> &middot; <?= (int) $b['duration_days'] ?> hari</div>
                                </td>
                                <td class="right num"><strong><?= e(rupiah_short($b['offered_price'])) ?></strong></td>
                                <td><?= status_badge((string) $b['status'], 'bid') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php View::endSection(); ?>
