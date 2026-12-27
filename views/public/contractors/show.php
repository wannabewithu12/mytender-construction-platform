<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', (string) $contractor['company_name']);
View::startSection('content');
?>
<div class="page-head">
    <div>
        <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.3rem;">
            <span class="badge badge-emerald">Terverifikasi MyTender</span>
            <span class="badge badge-navy"><?= e($contractor['business_entity']) ?></span>
            <span class="small" style="font-weight:700;color:var(--amber);">&#9733; <?= number_format((float) $contractor['rating_avg'], 1) ?> (<?= (int) $contractor['rating_count'] ?> ulasan)</span>
        </div>
        <h2><?= e($contractor['company_name']) ?></h2>
        <p><?= e($contractor['regency_name'] ?? '-') ?>, <?= e($contractor['province_name'] ?? '-') ?> &middot; <?= (int) $contractor['completed_projects_count'] ?> proyek selesai</p>
    </div>
    <div style="display:flex;gap:.5rem;">
        <?php if (auth_check() && auth_user()['role'] === 'client'): ?>
            <a href="<?= e(route('klien.bookings.index', ['contractor' => $contractor['id']])) ?>" class="btn btn-primary btn-sm">Direct Booking Kontraktor Ini</a>
        <?php elseif (!auth_check()): ?>
            <a href="<?= e(route('login')) ?>" class="btn btn-primary btn-sm">Masuk untuk Direct Booking</a>
        <?php endif; ?>
        <a href="<?= e(route('public.contractors.index')) ?>" class="btn btn-outline btn-sm">&larr; Katalog</a>
    </div>
</div>

<div class="grid-main">
    <div class="stack">
        <div class="card card-body">
            <h3 style="font-size:15px;margin-bottom:.5rem;">Tentang Perusahaan</h3>
            <p class="small" style="line-height:1.65;white-space:pre-line;"><?= e($contractor['description'] ?: 'Kontraktor konstruksi terverifikasi di MyTender.') ?></p>
            <?php if (!empty($specs)): ?>
                <div style="margin-top:.85rem;display:flex;gap:.4rem;flex-wrap:wrap;">
                    <?php foreach ($specs as $sp): ?>
                        <span class="badge badge-navy"><?= e($sp['name']) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-body">
            <h3 style="font-size:15px;margin-bottom:.85rem;">Katalog Layanan Jasa (<?= count($services) ?>)</h3>
            <?php if (empty($services)): ?>
                <p class="small muted">Kontraktor belum menambahkan paket layanan jasa.</p>
            <?php else: ?>
                <div class="stack" style="gap:.65rem;">
                    <?php foreach ($services as $sv): ?>
                        <div style="padding:.8rem;border:1px solid var(--border);border-radius:10px;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
                            <div>
                                <strong><?= e($sv['name']) ?></strong>
                                <div class="small muted"><?= e($sv['description'] ?: 'Estimasi durasi ' . ($sv['estimated_duration_days'] ?? 60) . ' hari') ?></div>
                            </div>
                            <div style="text-align:right;">
                                <strong style="color:var(--brand);"><?= e(rupiah($sv['price_min'])) ?> &ndash; <?= e(rupiah($sv['price_max'])) ?></strong>
                                <div class="small muted">per <?= e($sv['unit']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card card-body">
            <h3 style="font-size:15px;margin-bottom:.85rem;">Portofolio Proyek (<?= count($portfolios) ?>)</h3>
            <?php if (empty($portfolios)): ?>
                <p class="small muted">Belum ada portofolio yang ditampilkan.</p>
            <?php else: ?>
                <div class="grid-2" style="gap:1rem;">
                    <?php foreach ($portfolios as $pf): ?>
                        <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;">
                            <?php if (!empty($pf['cover_path'])): ?>
                                <img src="<?= e(storage_url($pf['cover_path'])) ?>" alt="<?= e($pf['title']) ?>" style="width:100%;height:140px;object-fit:cover;display:block;">
                            <?php endif; ?>
                            <div style="padding:.75rem;">
                                <strong><?= e($pf['title']) ?></strong>
                                <div class="small muted"><?= e($pf['location'] ?? '-') ?> &middot; <?= e((string) ($pf['year'] ?? '-')) ?><?= !empty($pf['project_value']) ? ' &middot; ' . e(rupiah($pf['project_value'])) : '' ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="stack">
        <div class="card card-body">
            <h3 style="font-size:15px;margin-bottom:.75rem;">Legalitas Terverifikasi</h3>
            <ul style="margin:0;padding-left:1.15rem;font-size:13.5px;display:grid;gap:.4rem;">
                <li>Badan Usaha: <strong><?= e($contractor['business_entity']) ?></strong></li>
                <?php if (!empty($contractor['nib'])): ?><li>NIB: <span class="mono"><?= e($contractor['nib']) ?></span></li><?php endif; ?>
                <?php if (!empty($contractor['business_qualification'])): ?><li>Kualifikasi SBU: <strong><?= e(ucfirst((string) $contractor['business_qualification'])) ?></strong></li><?php endif; ?>
                <?php foreach ($approvedDocs as $doc): ?>
                    <li>Dokumen <strong><?= e(strtoupper((string) $doc['type'])) ?></strong> <span class="badge badge-emerald">Disetujui</span></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="card card-body">
            <h3 style="font-size:15px;margin-bottom:.75rem;">Ulasan Klien (<?= count($reviews) ?>)</h3>
            <?php if (empty($reviews)): ?>
                <p class="small muted">Belum ada ulasan klien.</p>
            <?php else: ?>
                <div class="stack" style="gap:.75rem;">
                    <?php foreach ($reviews as $rv): ?>
                        <div style="padding:.75rem;border:1px solid var(--border);border-radius:10px;">
                            <div style="display:flex;justify-content:space-between;align-items:center;">
                                <strong class="small"><?= e($rv['client_name']) ?></strong>
                                <span class="small" style="color:var(--amber);font-weight:700;">&#9733; <?= (int) $rv['rating'] ?>/5</span>
                            </div>
                            <div class="small muted"><?= e($rv['project_title']) ?></div>
                            <p class="small" style="margin:.4rem 0 0;"><?= e($rv['comment']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php View::endSection(); ?>
