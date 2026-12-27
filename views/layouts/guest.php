<?php use Core\View; ?>
<!DOCTYPE html>
<html lang="<?= e(\Core\Translator::locale()) ?>">
<head>
    <?php View::partial('partials.head'); ?>
    <title><?= e(View::yieldSection('title', 'Masuk')) ?> — MyTender</title>
    <?= View::stack('head') ?>
</head>
<body>
<div class="auth">
    <aside class="auth-aside">
        <a href="<?= e(route('home')) ?>" class="brand" style="text-decoration:none;">
            <div class="brand-logo" aria-hidden="true">
                <?php View::partial('partials.brand-logo', ['size' => 'lg', 'idPrefix' => 'ga']); ?>
            </div>
            <div>
                <div class="brand-name">MyTender</div>
                <div class="brand-sub"><?= e(__('ui.nav.tagline')) ?></div>
            </div>
        </a>

        <div>
            <h2><?= e(__('ui.auth.aside_title')) ?></h2>
            <p class="lead"><?= e(__('ui.auth.aside_lead')) ?></p>

            <ul class="auth-points">
                <li>
                    <span class="tick"><?= icon_svg('shield') ?></span>
                    <div>
                        <strong>Kontraktor Terverifikasi</strong>
                        <span>Legalitas NIB, SIUJK, dan SBU diperiksa Admin sebelum bidding.</span>
                    </div>
                </li>
                <li>
                    <span class="tick"><?= icon_svg('wallet') ?></span>
                    <div>
                        <strong>Dana Aman di Escrow</strong>
                        <span>Pembayaran termin ditahan sistem dan cair setelah progres disetujui.</span>
                    </div>
                </li>
                <li>
                    <span class="tick"><?= icon_svg('file') ?></span>
                    <div>
                        <strong>Dokumen Kontrak Terpusat</strong>
                        <span>SPK, RAB, Addendum, hingga BAST tersimpan rapi di Project Vault.</span>
                    </div>
                </li>
            </ul>
        </div>

        <div class="auth-stepper">
            <b>1. Tender</b> &rarr;
            <b>2. Evaluasi RAB</b> &rarr;
            <b>3. SPK &amp; Escrow</b> &rarr;
            <b>4. Progres &amp; Termin</b> &rarr;
            <b>5. BAST</b>
        </div>
    </aside>

    <main class="auth-main">
        <div class="auth-top">
            <a href="<?= e(route('home')) ?>" class="auth-mobile-brand" style="text-decoration:none;">
                <?php View::partial('partials.brand-logo', ['size' => 'sm', 'idPrefix' => 'gm']); ?>
                <span class="auth-mobile-brand-text">
                    <strong>MyTender</strong>
                    <span><?= e(__('ui.nav.tagline')) ?></span>
                </span>
            </a>
            <div class="auth-top-actions">
                <?php View::partial('partials.lang-switcher', ['variant' => 'auth']); ?>
                <a href="<?= e(route('home')) ?>" class="auth-nav-btn">
                    <?= icon_svg('home', 15, 15) ?>
                    <span class="auth-nav-label"><?= e(__('ui.nav.home')) ?></span>
                </a>
                <button type="button" class="icon-btn auth-theme-btn" onclick="toggleTheme()" title="Ganti tema Light / Dark" aria-label="Ganti tema">
                    <span class="theme-light-only"><?= icon_svg('moon') ?></span>
                    <span class="theme-dark-only"><?= icon_svg('sun') ?></span>
                </button>
            </div>
        </div>

        <div class="auth-body">
            <div class="auth-card <?= e(View::yieldSection('card-class')) ?>">
                <?php View::partial('partials.flash'); ?>
                <?= View::yieldSection('content') ?>
            </div>
        </div>
    </main>
</div>
<?= View::stack('scripts') ?>
</body>
</html>
