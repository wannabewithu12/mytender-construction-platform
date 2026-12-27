<?php
$role = (string) (auth_user()['role'] ?? 'client');
$nav = match ($role) {
    'client' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'klien.dashboard', 'match' => ['klien.dashboard']],
        ['label' => __('ui.nav.my_projects'), 'icon' => 'briefcase-solid', 'route' => 'klien.projects.index', 'match' => ['klien.projects.*', 'klien.tenders.*', 'projects.*']],
        ['label' => __('ui.nav.payments'), 'icon' => 'card-solid', 'route' => 'klien.payments.index', 'match' => ['klien.payments.*']],
        ['label' => __('ui.nav.direct_booking'), 'icon' => 'calendar-solid', 'route' => 'klien.bookings.index', 'match' => ['klien.bookings.*']],
    ],
    'contractor' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'kontraktor.dashboard', 'match' => ['kontraktor.dashboard']],
        ['label' => 'Penawaran', 'icon' => 'gavel-solid', 'route' => 'kontraktor.bids.index', 'match' => ['kontraktor.bids.*', 'public.tenders.*']],
        ['label' => __('ui.nav.my_projects'), 'icon' => 'briefcase-solid', 'route' => 'kontraktor.projects.index', 'match' => ['kontraktor.projects.*', 'projects.*']],
        ['label' => __('ui.nav.payments'), 'icon' => 'card-solid', 'route' => 'kontraktor.payments.index', 'match' => ['kontraktor.payments.*']],
    ],
    'admin' => [
        ['label' => __('ui.nav.dashboard'), 'icon' => 'home-solid', 'route' => 'admin.dashboard', 'match' => ['admin.dashboard']],
        ['label' => __('ui.nav.tenders'), 'icon' => 'gavel-solid', 'route' => 'admin.tenders.index', 'match' => ['admin.tenders.*']],
        ['label' => 'Verifikasi', 'icon' => 'briefcase-solid', 'route' => 'admin.verification.index', 'match' => ['admin.verification.*', 'admin.disputes.*']],
        ['label' => 'Escrow', 'icon' => 'card-solid', 'route' => 'admin.escrow.index', 'match' => ['admin.escrow.*']],
    ],
    default => [],
};
?>
<nav class="mobile-bottom-nav" aria-label="Navigasi bawah">
    <?php foreach ($nav as $item): ?>
        <?php $isActive = route_is(...$item['match']); ?>
        <a href="<?= e(route($item['route'])) ?>" class="mobile-bottom-link<?= $isActive ? ' active' : '' ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
            <?= icon_svg($item['icon'], 19, 19) ?>
            <span><?= e($item['label']) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
