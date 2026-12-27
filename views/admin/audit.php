<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Audit Log Sistem');
View::startSection('page-title', 'Jejak Audit Aktivitas (Audit Log)');
View::startSection('page-subtitle', 'Catatan kronologis tidak dapat diubah (immutable) atas transaksi Escrow, moderasi, dan keamanan akun');
View::startSection('page-actions');
?>
<a href="<?= e(route('admin.settings.index')) ?>" class="btn btn-outline btn-sm">&larr; Pengaturan Platform</a>
<?php
View::endSection();
View::startSection('content');
?>
<form method="GET" action="<?= e(route('admin.audit.index')) ?>" class="filter-bar">
    <input type="search" name="event" class="input" style="max-width:360px;" value="<?= e($event) ?>" placeholder="Filter event (mis: escrow, tender, user.banned)...">
    <button type="submit" class="btn btn-primary btn-sm">Cari Event</button>
    <a href="<?= e(route('admin.audit.index')) ?>" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="card">
    <div class="card-header"><h3>100 Catatan Audit Terbaru</h3></div>
    <?php if (empty($logs)): ?>
        <div class="card-empty">Belum ada log audit tercatat.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Waktu</th><th>Aktor</th><th>Event</th><th>Keterangan</th><th>IP</th></tr></thead>
                <tbody>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td class="small mono"><?= e(tgl($l['created_at'], true)) ?></td>
                            <td class="small" data-label="Aktor"><strong><?= e($l['actor_name'] ?: 'Sistem') ?></strong><div class="cell-sub"><?= e($l['actor_email'] ?: '-') ?></div></td>
                            <td class="mono small" data-label="Event"><span class="badge badge-slate"><?= e($l['event']) ?></span></td>
                            <td class="small" data-label="Keterangan"><?= e($l['description'] ?: '-') ?></td>
                            <td class="mono small muted" data-label="IP"><?= e($l['ip_address'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
