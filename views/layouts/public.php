<?php use Core\View; ?>
<!DOCTYPE html>
<html lang="<?= e(\Core\Translator::locale()) ?>">
<head>
    <?php View::partial('partials.head'); ?>
    <title><?= e(View::yieldSection('title', 'MyTender')) ?> — MyTender</title>
    <?= View::stack('head') ?>
</head>
<body class="is-public">
<header class="public-header">
    <div class="public-header-inner">
        <a href="<?= e(route('home')) ?>" style="display:flex;align-items:center;gap:.65rem;color:#fff;text-decoration:none;">
            <div class="brand-logo" aria-hidden="true">
                <?php View::partial('partials.brand-logo', ['size' => 'md', 'idPrefix' => 'pub']); ?>
            </div>
            <div>
                <div class="brand-name">MyTender</div>
                <div class="brand-sub"><?= e(__('ui.nav.tagline')) ?></div>
            </div>
        </a>

        <nav class="public-nav">
            <a href="<?= e(route('home')) ?>" class="<?= route_is('home') ? 'active' : '' ?>"><?= e(__('ui.nav.home')) ?></a>
            <a href="<?= e(route('public.tenders.index')) ?>" class="<?= route_is('public.tenders.*') ? 'active' : '' ?>"><?= e(__('ui.nav.tenders')) ?></a>
            <a href="<?= e(route('public.contractors.index')) ?>" class="<?= route_is('public.contractors.*') ? 'active' : '' ?>"><?= e(__('ui.nav.contractors')) ?></a>
            <a href="<?= e(route('public.calculator')) ?>" class="<?= route_is('public.calculator') ? 'active' : '' ?>"><?= e(__('ui.nav.calculator')) ?></a>
            <a href="<?= e(route('public.transparency')) ?>" class="<?= route_is('public.transparency') ? 'active' : '' ?>"><?= e(__('ui.nav.transparency')) ?></a>
        </nav>

        <div class="public-header-actions">
            <span class="public-hide-mobile" style="display:inline-flex;"><?php View::partial('partials.lang-switcher', ['variant' => 'header']); ?></span>
            <button type="button" class="icon-btn icon-btn--dark public-menu-toggle" onclick="togglePublicMenu()" title="Menu navigasi" aria-label="Buka menu navigasi" aria-expanded="false" id="public-menu-btn">
                <?= icon_svg('menu') ?>
            </button>
            <button type="button" class="icon-btn icon-btn--dark" onclick="toggleTheme()" title="Ganti tema" aria-label="Ganti tema">
                <span class="theme-light-only"><?= icon_svg('moon') ?></span>
                <span class="theme-dark-only"><?= icon_svg('sun') ?></span>
            </button>
            <?php if (auth_check()): ?>
                <a href="<?= e(route('dashboard')) ?>" class="btn btn-primary btn-sm public-cta-btn"><?= e(__('ui.nav.dashboard')) ?> &rarr;</a>
            <?php else: ?>
                <a href="<?= e(route('login')) ?>" class="btn btn-ghost-dark btn-sm public-hide-mobile"><?= e(__('ui.nav.login')) ?></a>
                <a href="<?= e(route('register')) ?>" class="btn btn-primary btn-sm public-hide-mobile"><?= e(__('ui.nav.register')) ?></a>
            <?php endif; ?>
        </div>
    </div>

    <nav id="public-mobile-nav" class="public-mobile-nav" aria-label="Navigasi mobile" hidden>
        <a href="<?= e(route('home')) ?>" class="<?= route_is('home') ? 'active' : '' ?>"><?= e(__('ui.nav.home')) ?></a>
        <a href="<?= e(route('public.tenders.index')) ?>" class="<?= route_is('public.tenders.*') ? 'active' : '' ?>"><?= e(__('ui.nav.tenders')) ?></a>
        <a href="<?= e(route('public.contractors.index')) ?>" class="<?= route_is('public.contractors.*') ? 'active' : '' ?>"><?= e(__('ui.nav.contractors')) ?></a>
        <a href="<?= e(route('public.calculator')) ?>" class="<?= route_is('public.calculator') ? 'active' : '' ?>"><?= e(__('ui.nav.calculator')) ?></a>
        <a href="<?= e(route('public.transparency')) ?>" class="<?= route_is('public.transparency') ? 'active' : '' ?>"><?= e(__('ui.nav.transparency')) ?></a>
        <a href="<?= e(route('public.terms')) ?>" class="<?= route_is('public.terms') ? 'active' : '' ?>"><?= e(__('ui.nav.terms')) ?></a>
        <a href="<?= e(route('public.privacy')) ?>" class="<?= route_is('public.privacy') ? 'active' : '' ?>">Kebijakan Privasi</a>
        <div class="public-mobile-foot">
            <?php View::partial('partials.lang-switcher', ['variant' => 'header']); ?>
            <div class="public-mobile-auth">
                <?php if (auth_check()): ?>
                    <a href="<?= e(route('dashboard')) ?>" class="btn btn-primary btn-sm"><?= e(__('ui.nav.dashboard')) ?> &rarr;</a>
                <?php else: ?>
                    <a href="<?= e(route('login')) ?>" class="btn btn-outline-dark btn-sm"><?= e(__('ui.nav.login')) ?></a>
                    <a href="<?= e(route('register')) ?>" class="btn btn-primary btn-sm"><?= e(__('ui.nav.register')) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
</header>

<main class="public-wrap">
    <?php View::partial('partials.flash'); ?>
    <?= View::yieldSection('content') ?>
</main>

<footer class="public-footer">
    <div class="public-footer-inner">
        <div>
            <strong>MyTender</strong> &middot; <span class="muted"><?= e(__('ui.welcome.footer_tagline')) ?></span>
        </div>
        <div class="public-footer-links">
            <a href="<?= e(route('public.tenders.index')) ?>"><?= e(__('ui.nav.tenders')) ?></a>
            <a href="<?= e(route('public.contractors.index')) ?>"><?= e(__('ui.nav.contractors')) ?></a>
            <a href="<?= e(route('public.transparency')) ?>"><?= e(__('ui.nav.transparency')) ?></a>
            <a href="<?= e(route('public.terms')) ?>"><?= e(__('ui.nav.terms')) ?></a>
            <a href="<?= e(route('public.privacy')) ?>">Kebijakan Privasi</a>
        </div>
    </div>
</footer>

<?= View::stack('scripts') ?>
<script>
    function togglePublicMenu(force) {
        var nav = document.getElementById('public-mobile-nav');
        var btn = document.getElementById('public-menu-btn');
        if (!nav) return;
        var shouldOpen = typeof force === 'boolean' ? force : nav.hasAttribute('hidden');
        if (shouldOpen) nav.removeAttribute('hidden'); else nav.setAttribute('hidden', '');
        if (btn) btn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') togglePublicMenu(false);
    });
    document.addEventListener('click', function (e) {
        var hdr = document.querySelector('.public-header');
        var nav = document.getElementById('public-mobile-nav');
        if (hdr && nav && !nav.hasAttribute('hidden') && !hdr.contains(e.target)) {
            togglePublicMenu(false);
        }
    });
</script>
</body>
</html>
