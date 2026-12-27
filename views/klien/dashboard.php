<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Dashboard Klien');
View::startSection('page-title', 'Dashboard Pemilik Proyek');
View::startSection('page-subtitle', 'Pantau proyek konstruksi, penawaran tender, progres fisik, dan tagihan Escrow Anda');
View::startSection('page-actions');
?>
<div class="inline-actions">
    <a href="<?= e(route('klien.projects.create')) ?>" class="btn btn-primary btn-sm">+ Buat Proyek / Tender</a>
    <a href="<?= e(route('klien.bookings.index')) ?>" class="btn btn-outline btn-sm">Direct Booking</a>
</div>
<?php
View::endSection();
View::startSection('content');
?>
<section class="stats">
    <?= stat_card('Total Proyek', (string) $stats['total_projects'], '↑ ' . $stats['active_tenders'] . ' tender aktif', 'blue', 'gavel', route('klien.projects.index'), true) ?>
    <?= stat_card('Kontrak SPK Berjalan', (string) $stats['active_contracts'], '↑ Dilindungi Milestone Gate', 'purple', 'hardhat', route('klien.projects.index'), true) ?>
    <?= stat_card('Saldo Escrow Aktif', rupiah_short($stats['escrow_balance']), '↑ Ditahan aman sampai progres disetujui', 'emerald', 'wallet', route('klien.payments.index'), true) ?>
    <?= stat_card('Tagihan Menunggu Bayar', rupiah_short($stats['unpaid_total']), $stats['unpaid_count'] . ' invoice belum lunas', 'amber', 'check', route('klien.payments.index')) ?>
</section>

<?= dashboard_hero(
    __('ui.welcome.hero_title'),
    __('ui.dash.client_hero_sub'),
    __('ui.welcome.start_now'),
    route('klien.projects.create')
) ?>

<?php if (!empty($unpaidInvoices)): ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-header">
            <div><h3>Tagihan Menunggu Pembayaran</h3><p class="small muted">Segera lunasi ke Escrow agar pekerjaan termin dapat dimulai</p></div>
            <a href="<?= e(route('klien.payments.index')) ?>" class="btn btn-primary btn-sm">Buka Menu Pembayaran &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Invoice</th><th>Proyek</th><th>Jatuh Tempo</th><th class="right">Nominal</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($unpaidInvoices as $inv): ?>
                        <tr>
                            <td class="mono"><strong><?= e($inv['invoice_number']) ?></strong><div class="cell-sub"><?= e($inv['milestone_name'] ?? 'Tagihan Kontrak') ?></div></td>
                            <td data-label="Proyek"><?= e($inv['project_title']) ?><div class="cell-sub mono"><?= e($inv['contract_number']) ?></div></td>
                            <td class="small" data-label="Jatuh Tempo"><?= e(tgl($inv['due_date'])) ?></td>
                            <td class="right num" data-label="Nominal"><strong><?= e(rupiah($inv['total_amount'])) ?></strong></td>
                            <td class="right" data-label="Aksi"><a href="<?= e(route('klien.payments.index')) ?>" class="btn btn-primary btn-sm">Bayar</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div><h3>Proyek Terbaru Anda</h3><p class="small muted">Status pengadaan, jumlah penawaran masuk, dan progres kontrak</p></div>
        <a href="<?= e(route('klien.projects.index')) ?>" class="btn btn-outline btn-sm">Semua Proyek</a>
    </div>
    <?php if (empty($projects)): ?>
        <div class="card-empty">Belum ada proyek. Mulai dengan membuat Open Tender atau Direct Booking kontraktor terverifikasi.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek</th><th>Lokasi &amp; Metode</th><th class="right">Pagu / Kontrak</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($projects as $p): ?>
                        <tr>
                            <td><div class="cell-title"><?= e($p['title']) ?></div><div class="cell-sub mono"><?= e($p['code']) ?></div></td>
                            <td class="small" data-label="Lokasi &amp; Metode"><?= e($p['regency_name'] ?? '-') ?><div class="cell-sub"><?= e($p['procurement_method'] === 'open_tender' ? 'Open Tender' : 'Direct Booking') ?></div></td>
                            <td class="right num" data-label="Nilai"><strong><?= e(rupiah($p['current_value'] ?: $p['budget_ceiling'])) ?></strong></td>
                            <td data-label="Status">
                                <?= status_badge((string) $p['status'], 'project') ?>
                                <?php if ($p['tender_status']): ?><div class="cell-sub"><?= (int) $p['bids_count'] ?> penawaran</div><?php endif; ?>
                            </td>
                            <td class="right" data-label="Aksi">
                                <?php if ($p['contract_id']): ?>
                                    <a href="<?= e(route('projects.room', $p['code'])) ?>" class="btn btn-primary btn-sm">Ruang Proyek</a>
                                <?php elseif ($p['tender_id'] && (int) $p['bids_count'] > 0): ?>
                                    <a href="<?= e(route('klien.tenders.compare', $p['tender_id'])) ?>" class="btn btn-primary btn-sm">Komparasi (<?= (int) $p['bids_count'] ?>)</a>
                                <?php elseif ($p['tender_id']): ?>
                                    <a href="<?= e(route('public.tenders.show', $p['tender_id'])) ?>" class="btn btn-outline btn-sm">Detail Tender</a>
                                <?php else: ?>
                                    <a href="<?= e(route('klien.bookings.index')) ?>" class="btn btn-outline btn-sm">Lihat Booking</a>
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
