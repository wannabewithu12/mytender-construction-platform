<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Dashboard Admin');
View::startSection('page-title', 'Panel Kendali Administrator MyTender');
View::startSection('page-subtitle', 'Ringkasan pengguna, verifikasi kontraktor, moderasi tender, saldo Escrow, dan audit sistem');
View::startSection('page-actions');
?>
<div class="inline-actions">
    <a href="<?= e(route('admin.users.index')) ?>" class="btn btn-outline btn-sm">Kelola Pengguna</a>
    <a href="<?= e(route('admin.escrow.index')) ?>" class="btn btn-primary btn-sm">Kasir Escrow</a>
</div>
<?php
View::endSection();
View::startSection('content');
?>
<section class="stats">
    <?= stat_card('Total Pengguna', (string) $stats['total_users'], '↑ ' . $stats['clients_count'] . ' klien · ' . $stats['contractors_count'] . ' kontraktor', 'purple', 'users', route('admin.users.index'), true) ?>
    <?= stat_card('Antrean Verifikasi', (string) $stats['pending_verifications'], 'Kontraktor menunggu KYC', 'blue', 'shield', route('admin.verification.index')) ?>
    <?= stat_card('Tender Menunggu', (string) $stats['draft_tenders'], 'Perlu moderasi publikasi', 'amber', 'gavel', route('admin.tenders.index', ['status' => 'draft'])) ?>
    <?= stat_card('Saldo Escrow Aktif', rupiah_short($stats['escrow_balance']), '↑ ' . $stats['ready_disbursements'] . ' termin siap cair', 'emerald', 'wallet', route('admin.escrow.index'), true) ?>
    <?= stat_card('Total Dicairkan', rupiah_short($stats['total_disbursed']), '↑ Netto ke kontraktor', 'emerald', 'banknotes', route('admin.escrow.index'), true) ?>
    <?= stat_card('Pendapatan Fee Platform', rupiah_short($stats['total_platform_fee']), 'Akumulasi biaya layanan', 'blue', 'chart', route('admin.escrow.index')) ?>
    <?= stat_card('Sengketa Aktif', (string) $stats['open_disputes'], 'Memerlukan mediasi Admin', 'rose', 'alert', route('admin.disputes.index')) ?>
    <?= stat_card('Pengaturan & Audit', 'Kebijakan', 'Tarif fee, retensi & jejak audit', 'purple', 'cog', route('admin.settings.index')) ?>
</section>

<?= dashboard_hero(
    __('ui.dash.admin_hero_title'),
    __('ui.dash.admin_hero_sub'),
    __('ui.dash.admin_cta'),
    route('admin.escrow.index')
) ?>

<div class="grid-2" style="gap:1.25rem;align-items:start;">
    <div class="card">
        <div class="card-header">
            <div><h3>Kontraktor Menunggu Verifikasi</h3><p class="small muted">Segera tinjau legalitas NIB/SIUJK/SBU/NPWP</p></div>
            <a href="<?= e(route('admin.verification.index')) ?>" class="btn btn-outline btn-sm">Lihat Semua</a>
        </div>
        <?php if (empty($pendingContractors)): ?>
            <div class="card-empty">Tidak ada pengajuan verifikasi kontraktor yang tertunda.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Perusahaan</th><th>Pemilik</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($pendingContractors as $pc): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($pc['company_name']) ?></div><div class="cell-sub mono">NIB: <?= e($pc['nib'] ?: '-') ?></div></td>
                                <td class="small" data-label="Pemilik"><?= e($pc['owner_name']) ?><div class="cell-sub"><?= e($pc['email']) ?></div></td>
                                <td class="right" data-label="Aksi"><a href="<?= e(route('admin.verification.index', ['status' => 'pending'])) ?>" class="btn btn-primary btn-sm">Tinjau</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <div><h3>Log Audit Terbaru</h3><p class="small muted">Rekaman aktivitas kritikal sistem</p></div>
            <a href="<?= e(route('admin.audit.index')) ?>" class="btn btn-outline btn-sm">Audit Lengkap</a>
        </div>
        <?php if (empty($recentAudits)): ?>
            <div class="card-empty">Belum ada catatan log audit.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Peristiwa</th><th>Aktor</th><th>Waktu</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentAudits as $al): ?>
                            <tr>
                                <td><div class="mono small" style="font-weight:700;"><?= e($al['event']) ?></div><div class="cell-sub"><?= e($al['description'] ?? '-') ?></div></td>
                                <td class="small" data-label="Aktor"><?= e($al['actor_name'] ?: 'Sistem') ?></td>
                                <td class="small muted" data-label="Waktu"><?= e(tgl($al['created_at'], true)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php View::endSection(); ?>
