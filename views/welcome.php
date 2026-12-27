<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'E-Tender & Pemesanan Jasa Kontraktor Bangunan');
View::startSection('content');
?>
    <section class="hero-banner hero-banner--photo">
        <img
            src="<?= e(asset('images/hero-construction.jpg')) ?>"
            alt="Konstruksi bangunan modern dan tower crane"
            class="hero-banner-photo"
        >
        <div class="hero-banner-overlay" aria-hidden="true"></div>

        <div class="hero-banner-inner">
            <span class="badge" style="background:rgba(59,130,246,.24);color:#93C5FD;">
                <?= e(__('ui.welcome.badge')) ?>
            </span>
            <h1><?= e(__('ui.welcome.hero_title')) ?></h1>
            <p><?= e(__('ui.welcome.hero_subtitle')) ?></p>
            <div class="hero-actions">
                <?php if (auth_check()): ?>
                    <a href="<?= e(route('dashboard')) ?>" class="btn btn-hero"><?= e(__('ui.welcome.open_dashboard')) ?></a>
                    <a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-outline-dark"><?= e(__('ui.welcome.view_tenders')) ?></a>
                <?php else: ?>
                    <a href="<?= e(route('register', ['role' => 'client'])) ?>" class="btn btn-hero"><?= e(__('ui.welcome.start_now')) ?></a>
                    <a href="<?= e(route('register', ['role' => 'contractor'])) ?>" class="btn btn-outline-dark"><?= e(__('ui.welcome.register_contractor')) ?></a>
                    <a href="<?= e(route('public.calculator')) ?>" class="btn btn-ghost-dark"><?= e(__('ui.welcome.try_calculator')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="stats">
        <?= stat_card(
            __('ui.welcome.kpi_escrow'),
            rupiah_short($stats['escrow_held']),
            __('ui.welcome.kpi_escrow_hint'),
            'emerald',
            'wallet',
            route('public.transparency'),
            true
        ) ?>
        <?= stat_card(
            __('ui.welcome.kpi_tenders'),
            $stats['tenders'] . ' Tender',
            '↑ ' . $stats['bids'] . ' penawaran RAB',
            'blue',
            'gavel',
            route('public.tenders.index'),
            true
        ) ?>
        <?= stat_card(
            __('ui.welcome.kpi_contracts'),
            $stats['contracts'] . ' SPK',
            '↑ ' . $stats['vault_docs'] . ' arsip Vault',
            'purple',
            'hardhat',
            route('public.transparency'),
            true
        ) ?>
        <?= stat_card(
            __('ui.welcome.kpi_vendors'),
            $stats['verified_contractors'] . ' Verified',
            $stats['pending_contractors'] . ' tunggu verifikasi',
            'amber',
            'check',
            route('public.contractors.index'),
            false
        ) ?>
    </section>

    <!-- Alur Kerja -->
    <div class="section-bar">
        <div>
            <h2><?= e(__('ui.welcome.workflow_title')) ?></h2>
            <p><?= e(__('ui.welcome.workflow_sub')) ?></p>
        </div>
    </div>
    <section class="flow-grid">
        <div class="card flow-step">
            <div class="flow-num">1</div>
            <h3 style="font-size:14.5px;"><?= e(__('ui.welcome.step1_title')) ?></h3>
            <p class="small muted"><?= e(__('ui.welcome.step1_desc')) ?></p>
        </div>
        <div class="card flow-step">
            <div class="flow-num">2</div>
            <h3 style="font-size:14.5px;"><?= e(__('ui.welcome.step2_title')) ?></h3>
            <p class="small muted"><?= e(__('ui.welcome.step2_desc')) ?></p>
        </div>
        <div class="card flow-step">
            <div class="flow-num">3</div>
            <h3 style="font-size:14.5px;"><?= e(__('ui.welcome.step3_title')) ?></h3>
            <p class="small muted"><?= e(__('ui.welcome.step3_desc')) ?></p>
        </div>
        <div class="card flow-step">
            <div class="flow-num">4</div>
            <h3 style="font-size:14.5px;"><?= e(__('ui.welcome.step4_title', ['percent' => number_format($policy['retention_percent'] ?? 5, 0)])) ?></h3>
            <p class="small muted"><?= e(__('ui.welcome.step4_desc', ['days' => $policy['retention_days'] ?? 30])) ?></p>
        </div>
    </section>

    <!-- Tender Terbaru -->
    <div class="section-bar">
        <div>
            <h2><?= e(__('ui.welcome.latest_tenders')) ?></h2>
            <p><?= e(__('ui.welcome.latest_tenders_sub')) ?></p>
        </div>
        <a href="<?= e(route('public.tenders.index')) ?>" class="btn btn-outline btn-sm"><?= e(__('ui.welcome.all_tenders')) ?></a>
    </div>
    <?php if (empty($featuredTenders)): ?>
        <div class="card card-empty">Belum ada paket tender yang sedang dibuka saat ini.</div>
    <?php else: ?>
        <section class="cards-2">
            <?php foreach ($featuredTenders as $tender): ?>
                <div class="card card-body" style="display:flex;flex-direction:column;justify-content:space-between;gap:1rem;">
                    <div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.45rem;">
                            <span class="mono muted"><?= e($tender['tender_number']) ?></span>
                            <?= status_badge((string) $tender['status'], 'tender') ?>
                        </div>
                        <h3 style="font-size:15.5px;margin-bottom:.3rem;">
                            <a href="<?= e(route('public.tenders.show', $tender['id'])) ?>" style="color:var(--text);">
                                <?= e($tender['title']) ?>
                            </a>
                        </h3>
                        <p class="small muted">
                            <?= e($tender['regency_name'] ?? 'Indonesia') ?>
                            <?php if (!empty($tender['specialization_name'])): ?> &middot; <?= e($tender['specialization_name']) ?><?php endif; ?>
                        </p>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:flex-end;border-top:1px solid var(--border);padding-top:.85rem;">
                        <div>
                            <div class="small muted"><?= e(__('ui.welcome.budget_ceiling')) ?></div>
                            <div class="num" style="font-weight:700;font-size:15.5px;"><?= e(rupiah($tender['budget_ceiling'] ?? 0)) ?></div>
                        </div>
                        <a href="<?= e(route('public.tenders.show', $tender['id'])) ?>" class="btn btn-outline btn-sm">Detail (<?= (int) $tender['bids_total'] ?> Bid)</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <!-- Kontraktor Terverifikasi -->
    <div class="section-bar">
        <div>
            <h2><?= e(__('ui.welcome.verified_contractors')) ?></h2>
            <p><?= e(__('ui.welcome.verified_contractors_sub')) ?></p>
        </div>
        <a href="<?= e(route('public.contractors.index')) ?>" class="btn btn-outline btn-sm"><?= e(__('ui.welcome.all_contractors')) ?></a>
    </div>
    <?php if (empty($featuredContractors)): ?>
        <div class="card card-empty">Belum ada kontraktor terverifikasi.</div>
    <?php else: ?>
        <section class="grid-3">
            <?php foreach ($featuredContractors as $vendor): ?>
                <div class="card card-body" style="display:flex;flex-direction:column;justify-content:space-between;gap:1rem;">
                    <div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.45rem;">
                            <span class="small muted"><?= e($vendor['business_entity']) ?></span>
                            <?= status_badge((string) $vendor['verification_status'], 'verification') ?>
                        </div>
                        <h3 style="font-size:15.5px;margin-bottom:.25rem;">
                            <a href="<?= e(route('public.contractors.show', $vendor['slug'])) ?>" style="color:var(--text);">
                                <?= e($vendor['company_name']) ?>
                            </a>
                        </h3>
                        <p class="small muted"><?= e($vendor['regency_name'] ?? $vendor['province_name'] ?? 'Indonesia') ?> &middot; Rating <?= number_format((float) $vendor['rating_avg'], 1) ?>/5</p>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--border);padding-top:.75rem;">
                        <span class="small muted"><?= e(__('ui.welcome.completed_projects', ['count' => (int) $vendor['completed_projects_count']])) ?></span>
                        <a href="<?= e(route('public.contractors.show', $vendor['slug'])) ?>" class="btn btn-outline btn-sm"><?= e(__('ui.welcome.view_profile')) ?></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php View::endSection(); ?>
