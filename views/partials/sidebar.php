<?php
$user = auth_user();
$role = (string) ($user['role'] ?? 'client');
$menus = match ($role) {
    'client' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'klien.dashboard'],
        ['label' => __('ui.nav.tender_projects'), 'icon' => 'gavel-solid', 'route' => 'klien.projects.create', 'match' => 'klien.projects.create|public.tenders.*'],
        ['label' => __('ui.nav.my_projects'), 'icon' => 'briefcase-solid', 'route' => 'klien.projects.index', 'match' => 'klien.projects.index|klien.tenders.*|projects.*'],
        ['label' => __('ui.nav.payments'), 'icon' => 'card-solid', 'route' => 'klien.payments.index', 'match' => 'klien.payments.*'],
        ['label' => __('ui.nav.direct_booking'), 'icon' => 'calendar-solid', 'route' => 'klien.bookings.index', 'match' => 'klien.bookings.*|public.contractors.*|public.calculator'],
    ],
    'contractor' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'kontraktor.dashboard'],
        ['label' => __('ui.nav.tender_projects'), 'icon' => 'gavel-solid', 'route' => 'public.tenders.index', 'match' => 'public.tenders.*'],
        ['label' => 'Penawaran Saya', 'icon' => 'file', 'route' => 'kontraktor.bids.index', 'match' => 'kontraktor.bids.*'],
        ['label' => __('ui.nav.my_projects'), 'icon' => 'briefcase-solid', 'route' => 'kontraktor.projects.index', 'match' => 'kontraktor.projects.*|projects.*'],
        ['label' => __('ui.nav.payments'), 'icon' => 'card-solid', 'route' => 'kontraktor.payments.index', 'match' => 'kontraktor.payments.*'],
        ['label' => 'Portofolio & Jasa', 'icon' => 'grid', 'route' => 'kontraktor.portfolio.index', 'match' => 'kontraktor.portfolio.*'],
        ['label' => 'Profil & Legalitas', 'icon' => 'settings-solid', 'route' => 'kontraktor.profile.edit', 'match' => 'kontraktor.profile.*'],
    ],
    'admin' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'admin.dashboard'],
        ['label' => __('ui.nav.tender_moderation'), 'icon' => 'gavel-solid', 'route' => 'admin.tenders.index', 'match' => 'admin.tenders.*'],
        ['label' => 'Verifikasi KYC', 'icon' => 'shield', 'route' => 'admin.verification.index', 'match' => 'admin.verification.*'],
        ['label' => __('ui.nav.payments'), 'icon' => 'card-solid', 'route' => 'admin.escrow.index', 'match' => 'admin.escrow.*'],
        ['label' => 'Mediasi Sengketa', 'icon' => 'alert', 'route' => 'admin.disputes.index', 'match' => 'admin.disputes.*'],
        ['label' => 'Pengguna', 'icon' => 'user', 'route' => 'admin.users.index', 'match' => 'admin.users.*'],
        ['label' => 'Pengaturan & Audit', 'icon' => 'settings-solid', 'route' => 'admin.settings.index', 'match' => 'admin.settings.*|admin.audit.*'],
    ],
    default => [],
};
?>
<aside id="app-sidebar" class="sidebar" aria-label="Navigasi utama">
    <a href="<?= e(route('dashboard')) ?>" class="sidebar-brand" style="text-decoration:none;">
        <div class="brand-logo" aria-hidden="true">
            <?php \Core\View::partial('partials.brand-logo', ['size' => 'lg', 'idPrefix' => 'sb']); ?>
        </div>
        <div>
            <div class="brand-name">MyTender</div>
            <div class="brand-sub"><?= e(__('ui.nav.tagline')) ?></div>
        </div>
    </a>

    <ul class="nav">
        <?php foreach ($menus as $item): ?>
            <?php
            $patterns = isset($item['match']) ? explode('|', $item['match']) : [$item['route']];
            $isActive = route_is(...$patterns);
            ?>
            <li>
                <a href="<?= e(route($item['route'])) ?>" class="<?= $isActive ? 'active' : '' ?>">
                    <?= icon_svg($item['icon'], 20, 20) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>

        <li class="nav-divider" aria-hidden="true"></li>

        <li>
            <form method="POST" action="<?= e(route('logout')) ?>" class="nav-logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="nav-logout-btn">
                    <?= icon_svg('logout', 20, 20) ?>
                    <span><?= e(__('ui.nav.logout')) ?></span>
                </button>
            </form>
        </li>
    </ul>

    <div class="sidebar-mobile-tools">
        <?php \Core\View::partial('partials.lang-switcher', ['variant' => 'header']); ?>
        <button type="button" class="icon-btn sidebar-mobile-theme-btn" onclick="toggleTheme()" title="Ganti tema Light / Dark" aria-label="Ganti tema">
            <span class="theme-light-only"><?= icon_svg('moon') ?></span>
            <span class="theme-dark-only"><?= icon_svg('sun') ?></span>
        </button>
    </div>

    <?php if (is_file(BASE_PATH . '/public/images/sidebar-crane.png')): ?>
        <div class="sidebar-artwork" aria-hidden="true">
            <img src="<?= e(asset('images/sidebar-crane.png')) ?>" alt="" class="sidebar-artwork-img">
        </div>
    <?php endif; ?>
</aside>
