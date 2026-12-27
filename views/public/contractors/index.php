<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Katalog Kontraktor Terverifikasi');
View::startSection('content');
?>
<div class="page-head">
    <div>
        <h2>Katalog Kontraktor Terverifikasi</h2>
        <p>Seluruh kontraktor pada katalog ini telah melewati verifikasi dokumen legalitas oleh Admin MyTender</p>
    </div>
</div>

<form method="GET" action="<?= e(route('public.contractors.index')) ?>" class="filter-bar">
    <input name="q" type="search" class="input" value="<?= e($q) ?>" placeholder="Nama PT/CV, kota...">
    <select name="specialization_id" class="select">
        <option value="">Semua Spesialisasi</option>
        <?php foreach ($specializations as $sp): ?>
            <option value="<?= (int) $sp['id'] ?>" <?= (string) $specId === (string) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="province_id" class="select">
        <option value="">Semua Provinsi</option>
        <?php foreach ($provinces as $pr): ?>
            <option value="<?= e($pr['id']) ?>" <?= $provId === (string) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Cari</button>
    <a href="<?= e(route('public.contractors.index')) ?>" class="btn btn-outline btn-sm">Reset</a>
</form>

<?php if (empty($contractors)): ?>
    <div class="card card-empty">Belum ada kontraktor terverifikasi yang cocok dengan filter Anda.</div>
<?php else: ?>
    <div class="grid-3">
        <?php foreach ($contractors as $c): ?>
            <div class="card card-body" style="display:flex;flex-direction:column;gap:.5rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span class="badge badge-emerald">Terverifikasi</span>
                    <span class="small" style="font-weight:700;color:var(--amber);">&#9733; <?= number_format((float) $c['rating_avg'], 1) ?> (<?= (int) $c['rating_count'] ?>)</span>
                </div>
                <h3 style="font-size:15.5px;margin:0;"><?= e($c['company_name']) ?></h3>
                <div class="small muted"><?= e($c['business_entity']) ?> &middot; <?= e($c['regency_name'] ?? $c['province_name'] ?? 'Indonesia') ?></div>
                <p class="small muted" style="margin:0;"><?= e(str_limit((string) ($c['description'] ?: 'Kontraktor konstruksi terverifikasi MyTender.'), 110)) ?></p>
                <div class="small muted" style="margin-top:auto;padding-top:.55rem;border-top:1px solid var(--border);">
                    <?= (int) $c['completed_projects_count'] ?> proyek selesai &middot; <?= (int) $c['portfolio_count'] ?> portofolio &middot; <?= (int) $c['service_count'] ?> layanan
                </div>
                <a href="<?= e(route('public.contractors.show', $c['slug'])) ?>" class="btn btn-outline btn-sm" style="width:100%;justify-content:center;">Lihat Profil &amp; Direct Booking</a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php View::endSection(); ?>
