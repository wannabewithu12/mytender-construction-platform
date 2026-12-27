<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Pencairan Dana & Retensi');
View::startSection('page-title', 'Pencairan Dana Escrow & Retensi');
View::startSection('page-subtitle', 'Riwayat pencairan termin bersih, potongan biaya platform, dan saldo retensi masa pemeliharaan');
View::startSection('content');
?>
<?php if (empty($profile['bank_name']) || empty($profile['bank_account_number']) || empty($profile['bank_account_holder'])): ?>
    <div class="alert alert-warning" style="margin-bottom:1.25rem;">
        <div><strong>Rekening Bank Belum Lengkap!</strong> Admin tidak dapat memproses pencairan dana Escrow sebelum Anda melengkapi nama bank, nomor rekening, dan nama pemilik rekening di Profil Perusahaan.</div>
        <a href="<?= e(route('kontraktor.profile.edit')) ?>" class="btn btn-primary btn-sm alert-cta">Lengkapi Rekening</a>
    </div>
<?php else: ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
            <div>
                <div class="small muted">Rekening Tujuan Pencairan Dana</div>
                <div style="font-weight:700;font-size:1.05rem;"><?= e($profile['bank_name'] ?: '-') ?> &middot; <span class="mono"><?= e($profile['bank_account_number']) ?></span></div>
                <div class="small muted">a.n. <?= e($profile['bank_account_holder'] ?: $profile['company_name']) ?></div>
            </div>
            <a href="<?= e(route('kontraktor.profile.edit')) ?>" class="btn btn-outline btn-sm">Ubah Rekening</a>
        </div>
    </div>
<?php endif; ?>

<section class="stats">
    <?= stat_card('Total Nilai Bruto', rupiah_short($stats['total_gross']), 'Akumulasi termin dicairkan', 'navy', 'banknotes') ?>
    <?= stat_card('Biaya Layanan Platform', rupiah_short($stats['total_fee']), 'Sesuai tarif kontrak', 'amber', 'receipt') ?>
    <?= stat_card('Total Diterima Bersih', rupiah_short($stats['total_net']), 'Transfer ke rekening perusahaan', 'emerald', 'check') ?>
    <?= stat_card('Dana Retensi Ditahan', rupiah_short($stats['retention_held']), 'Dilepas pasca BAST II (FHO)', 'violet', 'shield') ?>
</section>

<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header"><h3>Riwayat Pencairan Dana (Disbursement)</h3></div>
    <?php if (empty($disbursements)): ?>
        <div class="card-empty">Belum ada riwayat pencairan dana Escrow.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Nomor &amp; Tanggal</th>
                        <th>Proyek &amp; Termin</th>
                        <th class="right">Bruto</th>
                        <th class="right">Fee + Retensi</th>
                        <th class="right">Netto Diterima</th>
                        <th>Ref. Transfer</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disbursements as $d): ?>
                        <tr>
                            <td class="mono small"><strong><?= e($d['disbursement_number']) ?></strong><div class="cell-sub"><?= e(tgl($d['processed_at'], true)) ?></div></td>
                            <td data-label="Proyek">
                                <div class="cell-title"><a href="<?= e(route('projects.room', $d['project_code'])) ?>"><?= e($d['project_title']) ?></a></div>
                                <div class="cell-sub"><?= e($d['milestone_name'] ?: strtoupper((string) $d['type'])) ?> &middot; <span class="mono"><?= e($d['contract_number']) ?></span></div>
                            </td>
                            <td class="right num" data-label="Bruto"><?= e(rupiah($d['gross_amount'])) ?></td>
                            <td class="right num small" data-label="Potongan" style="color:var(--rose);">-<?= e(rupiah((float) $d['platform_fee'] + (float) $d['retention_deducted'])) ?></td>
                            <td class="right num" data-label="Netto" style="color:var(--emerald);"><strong><?= e(rupiah($d['net_amount'])) ?></strong></td>
                            <td class="mono small" data-label="Ref. Transfer"><?= e($d['transfer_reference'] ?: '-') ?><div class="cell-sub"><?= e($d['bank_name']) ?> <?= e($d['bank_account_number']) ?></div></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><h3>Dana Retensi Masa Pemeliharaan</h3></div>
    <?php if (empty($retentions)): ?>
        <div class="card-empty">Belum ada dana retensi tercatat.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek &amp; Kontrak</th><th class="right">Nominal Retensi</th><th>Jatuh Tempo Pelepasan</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($retentions as $r): ?>
                        <tr>
                            <td><div class="cell-title"><a href="<?= e(route('projects.room', $r['project_code'])) ?>"><?= e($r['project_title']) ?></a></div><div class="cell-sub mono"><?= e($r['contract_number']) ?></div></td>
                            <td class="right num" data-label="Nominal"><strong><?= e(rupiah($r['amount'])) ?></strong></td>
                            <td class="small" data-label="Jatuh Tempo"><?= e(tgl($r['release_due_at'])) ?></td>
                            <td data-label="Status"><?= status_badge((string) $r['status'], 'retention') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
