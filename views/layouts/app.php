<?php
use Core\Auth;
use Core\Session;
use Core\View;

$user = (array) Auth::user();
$uid = (int) $user['id'];
$displayName = trim((string) preg_replace('/\s*\([^)]*\)/', '', (string) $user['name'])) ?: (string) $user['name'];
$parts = array_values(array_filter(explode(' ', $displayName)));
$initials = '';
foreach (array_slice($parts, 0, 2) as $p) {
    $initials .= mb_strtoupper(mb_substr($p, 0, 1));
}
$roleShort = match ((string) $user['role']) {
    'client'     => __('ui.roles.client'),
    'contractor' => __('ui.roles.contractor'),
    'admin'      => __('ui.roles.admin'),
    default      => ucfirst((string) $user['role']),
};

$db = db();
$hasNotif = (int) $db->fetchValue("SELECT COUNT(*) FROM notifications WHERE notifiable_type = 'App\\\\Models\\\\User' AND notifiable_id = ? AND read_at IS NULL", [$uid], 0) > 0;
if (!$hasNotif) {
    if ($user['role'] === 'client') {
        $hasNotif = (int) $db->fetchValue("SELECT COUNT(*) FROM invoices i JOIN contracts c ON c.id = i.contract_id JOIN projects p ON p.id = c.project_id WHERE c.client_id = ? AND p.deleted_at IS NULL AND i.status IN ('unpaid','overdue')", [$uid], 0) > 0
            || (int) $db->fetchValue("SELECT COUNT(*) FROM bookings b JOIN projects p ON p.id = b.project_id WHERE p.client_id = ? AND p.deleted_at IS NULL AND b.status = 'quoted' AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id)", [$uid], 0) > 0
            || (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE p.client_id = ? AND p.deleted_at IS NULL AND (t.status = 'evaluation' OR (t.status = 'published' AND t.bid_deadline <= NOW())) AND NOT EXISTS (SELECT 1 FROM contracts c WHERE c.project_id = p.id) AND EXISTS (SELECT 1 FROM bids b WHERE b.tender_id = t.id AND b.status IN ('submitted','shortlisted'))", [$uid], 0) > 0;
    } elseif ($user['role'] === 'contractor') {
        $cp = Auth::contractorProfile();
        if ($cp) {
            $cid = (int) $cp['id'];
            $hasNotif = (int) $db->fetchValue("SELECT COUNT(*) FROM bookings b JOIN projects p ON p.id = b.project_id WHERE b.contractor_profile_id = ? AND p.deleted_at IS NULL AND b.status IN ('requested','survey_scheduled','surveyed')", [$cid], 0) > 0
                || (int) $db->fetchValue("SELECT COUNT(*) FROM contracts c JOIN projects p ON p.id = c.project_id WHERE c.contractor_profile_id = ? AND p.deleted_at IS NULL AND c.status = 'pending_signature'", [$cid], 0) > 0;
        }
    } elseif ($user['role'] === 'admin') {
        $hasNotif = (int) $db->fetchValue("SELECT COUNT(*) FROM tenders t JOIN projects p ON p.id = t.project_id WHERE t.status = 'draft' AND p.deleted_at IS NULL", [], 0) > 0
            || (int) $db->fetchValue("SELECT COUNT(*) FROM contractor_profiles cp JOIN users u ON u.id = cp.user_id WHERE cp.verification_status = 'pending' AND cp.deleted_at IS NULL AND u.deleted_at IS NULL", [], 0) > 0
            || (int) $db->fetchValue("SELECT COUNT(*) FROM milestones m JOIN contracts c ON c.id = m.contract_id JOIN projects p ON p.id = c.project_id WHERE m.status = 'approved' AND p.deleted_at IS NULL AND c.status NOT IN ('terminated','suspended')", [], 0) > 0
            || (int) $db->fetchValue("SELECT COUNT(*) FROM disputes d JOIN contracts c ON c.id = d.contract_id JOIN projects p ON p.id = c.project_id WHERE p.deleted_at IS NULL AND d.status IN ('open','under_review','awaiting_response')", [], 0) > 0;
    }
}

$deviceInfo = Session::get('current_device_info') ?: (new \App\Services\DeviceDetectorService())->detect(request());
$deviceIconName = ($deviceInfo['device_type'] ?? 'desktop') === 'mobile' ? 'smartphone' : (($deviceInfo['device_type'] ?? 'desktop') === 'tablet' ? 'tablet' : 'monitor');
$activeDeviceCount = (int) $db->fetchValue('SELECT COUNT(*) FROM user_login_devices WHERE user_id = ? AND logged_out_at IS NULL', [$uid], 1);
$idleMinutes = $user['role'] === 'admin'
    ? max(1, (int) config('session.admin_idle_timeout_minutes', 15))
    : max(1, (int) config('session.idle_timeout_minutes', 30));
?>
<!DOCTYPE html>
<html lang="<?= e(\Core\Translator::locale()) ?>">
<head>
    <?php View::partial('partials.head'); ?>
    <title><?= e(View::yieldSection('title', 'Dashboard')) ?> — MyTender</title>
    <?= View::stack('head') ?>
</head>
<body>
<div class="app">
    <?php View::partial('partials.sidebar'); ?>
    <div id="sidebar-backdrop" class="backdrop" onclick="toggleSidebar(false)"></div>

    <div class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="icon-btn menu-toggle" onclick="toggleSidebar()" aria-label="Buka menu">
                    <?= icon_svg('menu') ?>
                </button>
                <form action="<?= e(route('public.tenders.index')) ?>" method="GET" class="topbar-search" role="search">
                    <?= icon_svg('search', 16, 16, 'search-icon') ?>
                    <input type="search" name="q" value="<?= e((string) request()->query('q', '')) ?>" placeholder="<?= e(__('ui.nav.search_placeholder')) ?>" aria-label="Cari tender">
                </form>
            </div>

            <div class="topbar-actions">
                <?php View::partial('partials.lang-switcher'); ?>

                <button type="button" class="icon-btn" onclick="toggleTheme()" title="Ganti tema Light / Dark" aria-label="Ganti tema">
                    <span class="theme-light-only"><?= icon_svg('moon') ?></span>
                    <span class="theme-dark-only"><?= icon_svg('sun') ?></span>
                </button>

                <div class="notif-menu">
                    <button type="button" id="notif-menu-btn" class="icon-btn" onclick="toggleNotifMenu()" title="Notifikasi Terkini" aria-label="Notifikasi" aria-expanded="false" aria-haspopup="true">
                        <?= icon_svg('bell') ?>
                        <span id="notif-bell-dot" class="notif-dot" aria-hidden="true" <?= !$hasNotif ? 'style="display:none;"' : '' ?>></span>
                    </button>
                    <div id="notif-dropdown" class="dropdown notif-popover" role="menu" aria-label="Notifikasi Terkini">
                        <div class="notif-pop-head">
                            <div style="display:flex;align-items:center;gap:.45rem;">
                                <strong>Notifikasi</strong>
                                <span id="notif-count-badge" class="notif-pop-badge" style="display:none;">0</span>
                            </div>
                            <button type="button" id="notif-read-all-btn" class="notif-read-all" onclick="markAllNotifRead()" style="display:none;">Tandai dibaca</button>
                        </div>
                        <div id="notif-list" class="notif-pop-list">
                            <div class="notif-pop-empty">Memuat notifikasi terkini...</div>
                        </div>
                    </div>
                </div>

                <div class="user-menu">
                    <button type="button" class="user-trigger" onclick="toggleUserMenu()" aria-expanded="false" id="user-menu-btn">
                        <span class="avatar"><?= e($initials ?: 'MT') ?></span>
                        <span class="u-text">
                            <span class="u-name" style="display:block;" title="<?= e($user['name']) ?>"><?= e($displayName) ?></span>
                            <span class="u-role" style="display:block;"><?= e($roleShort) ?></span>
                        </span>
                        <?= icon_svg('chevron-down', 14, 14, 'u-chevron') ?>
                    </button>

                    <div id="user-dropdown" class="dropdown" role="menu">
                        <div class="dropdown-head">
                            <strong><?= e($user['name']) ?></strong>
                            <span><?= e($user['email']) ?></span>
                            <div class="dropdown-device-chip" title="Perangkat yang sedang digunakan">
                                <?= icon_svg($deviceIconName, 13, 13) ?>
                                <span><?= e($deviceInfo['browser_name'] ?? 'Browser') ?> &middot; <?= e($deviceInfo['os_name'] ?? 'OS') ?></span>
                                <?php if ($activeDeviceCount > 1): ?>
                                    <span class="dropdown-device-count"><?= $activeDeviceCount ?> sesi</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <hr>
                        <a href="<?= e(route('account.edit')) ?>"><?= icon_svg('user', 15, 15) ?><span><?= e(__('ui.nav.account_settings')) ?></span></a>
                        <a href="<?= e(route('account.edit')) ?>#perangkat-aktif"><?= icon_svg($deviceIconName, 15, 15) ?><span>Perangkat Login (<?= max(1, $activeDeviceCount) ?>)</span></a>
                        <a href="<?= e(route('home')) ?>"><?= icon_svg('home', 15, 15) ?><span><?= e(__('ui.nav.public_home')) ?></span></a>
                        <?php if ($user['role'] === 'admin'): ?>
                            <a href="<?= e(route('admin.users.index')) ?>"><?= icon_svg('shield', 15, 15) ?><span>Manajemen Pengguna</span></a>
                            <a href="<?= e(route('admin.audit.index')) ?>"><?= icon_svg('history', 15, 15) ?><span>Audit Trail</span></a>
                        <?php endif; ?>
                        <hr>
                        <form method="POST" action="<?= e(route('logout')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="danger"><?= icon_svg('logout', 15, 15) ?><span><?= e(__('ui.nav.logout')) ?></span></button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php if (View::hasSection('page-title')): ?>
                <div class="page-head">
                    <div>
                        <h2><?= e(View::yieldSection('page-title')) ?></h2>
                        <?php if (View::hasSection('page-subtitle')): ?>
                            <p><?= e(View::yieldSection('page-subtitle')) ?></p>
                        <?php endif; ?>
                    </div>
                    <?= View::yieldSection('page-actions') ?>
                </div>
            <?php endif; ?>
            <?php if (empty($user['email_verified_at']) && $user['role'] !== 'admin'): ?>
                <div class="alert alert-warning" role="alert">
                    <?= icon_svg('alert', 18, 18) ?>
                    <div>
                        <strong>Email Anda belum diverifikasi.</strong>
                        Verifikasi alamat email <strong><?= e($user['email']) ?></strong> terlebih dahulu sebelum membuat tender, mengirim penawaran, atau melakukan Direct Booking.
                    </div>
                    <form method="POST" action="<?= e(route('email.resend')) ?>" class="alert-cta">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Kirim Ulang Email</button>
                    </form>
                </div>
            <?php endif; ?>
            <?php View::partial('partials.flash'); ?>
            <?= View::yieldSection('content') ?>
        </main>
    </div>
</div>

<?php View::partial('partials.mobile-bottom-nav'); ?>

<form id="auto-logout-form" method="POST" action="<?= e(route('logout')) ?>" style="display:none;">
    <?= csrf_field() ?>
    <input type="hidden" name="reason" id="auto-logout-reason" value="idle">
</form>

<div id="session-expiry-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="session-modal-title" hidden>
    <div class="modal-dialog" style="max-width:430px;">
        <div class="modal-head">
            <div>
                <h2 id="session-modal-title">Sesi Login Hampir Berakhir</h2>
                <p class="small muted">Demi keamanan akun Anda, sesi akan berakhir otomatis</p>
            </div>
        </div>
        <div class="modal-body">
            <p class="small" style="font-size:13.5px;">
                Tidak ada aktivitas terdeteksi. Anda akan keluar otomatis dalam
                <strong id="session-expiry-countdown" style="color:var(--amber);">60 detik</strong>.
            </p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-outline btn-sm" id="session-logout-now-btn">Keluar Sekarang</button>
            <button type="button" class="btn btn-primary btn-sm" id="session-continue-btn">Lanjutkan Sesi</button>
        </div>
    </div>
</div>

<script>
    function toggleSidebar(force) {
        var sidebar = document.getElementById('app-sidebar');
        var backdrop = document.getElementById('sidebar-backdrop');
        var open = typeof force === 'boolean' ? force : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('open', open);
    }
    function toggleUserMenu() {
        var nDd = document.getElementById('notif-dropdown');
        var nBtn = document.getElementById('notif-menu-btn');
        if (nDd) nDd.classList.remove('open');
        if (nBtn) nBtn.setAttribute('aria-expanded', 'false');
        var uDd = document.getElementById('user-dropdown');
        var uBtn = document.getElementById('user-menu-btn');
        var open = !uDd.classList.contains('open');
        uDd.classList.toggle('open', open);
        if (uBtn) uBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    function escapeNotifHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function safeNotifUrl(url) {
        var u = String(url || '').trim();
        if (u.startsWith('/') && !u.startsWith('//')) return u;
        if (u.startsWith('http://') || u.startsWith('https://')) return u;
        return '<?= e(route('dashboard')) ?>';
    }
    function toggleNotifMenu() {
        var uDd = document.getElementById('user-dropdown');
        var uBtn = document.getElementById('user-menu-btn');
        if (uDd) uDd.classList.remove('open');
        if (uBtn) uBtn.setAttribute('aria-expanded', 'false');
        var dd = document.getElementById('notif-dropdown');
        var btn = document.getElementById('notif-menu-btn');
        var open = !dd.classList.contains('open');
        dd.classList.toggle('open', open);
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) loadNotifFeed();
    }
    function loadNotifFeed() {
        var list = document.getElementById('notif-list');
        var badge = document.getElementById('notif-count-badge');
        var dot = document.getElementById('notif-bell-dot');
        var readAllBtn = document.getElementById('notif-read-all-btn');
        fetch('<?= e(route('notifications.feed')) ?>', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            var items = Array.isArray(data.items) ? data.items : [];
            var unread = Number(data.unread_count || 0);
            var storedUnread = Number(data.stored_unread || 0);
            if (badge) { badge.textContent = unread; badge.style.display = unread > 0 ? '' : 'none'; }
            if (dot) dot.style.display = unread > 0 ? '' : 'none';
            if (readAllBtn) readAllBtn.style.display = storedUnread > 0 ? '' : 'none';
            if (items.length === 0) { list.innerHTML = '<div class="notif-pop-empty">Belum ada notifikasi terkini.</div>'; return; }
            list.innerHTML = items.map(function (item) {
                var tone = ['amber', 'emerald', 'rose', 'blue'].indexOf(item.tone) !== -1 ? item.tone : 'blue';
                var cls = 'notif-pop-item' + (item.unread ? ' is-unread' : '');
                var dataAttr = item.source === 'stored' && item.unread ? ' data-notif-read="' + escapeNotifHtml(item.id) + '"' : '';
                return '<a href="' + escapeNotifHtml(safeNotifUrl(item.url)) + '" class="' + cls + '"' + dataAttr + '>'
                    + '<span class="notif-pop-dot notif-tone-' + tone + '"></span>'
                    + '<div style="min-width:0;flex:1;"><div class="notif-pop-title">' + escapeNotifHtml(item.title) + '</div>'
                    + '<div class="notif-pop-msg">' + escapeNotifHtml(item.message) + '</div>'
                    + '<div class="notif-pop-time">' + escapeNotifHtml(item.time_ago) + '</div></div></a>';
            }).join('');
        })
        .catch(function () { list.innerHTML = '<div class="notif-pop-empty">Gagal memuat notifikasi.</div>'; });
    }
    document.getElementById('notif-list')?.addEventListener('click', function (e) {
        var link = e.target.closest('a[data-notif-read]');
        if (link) markNotifRead(link.getAttribute('data-notif-read'));
    });
    function markNotifRead(id) {
        var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        fetch('/notifikasi/' + encodeURIComponent(id) + '/baca', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin', keepalive: true });
    }
    function markAllNotifRead() {
        var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        fetch('<?= e(route('notifications.read-all')) ?>', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' }).then(loadNotifFeed);
    }
    document.addEventListener('click', function (e) {
        var um = document.querySelector('.user-menu'), udd = document.getElementById('user-dropdown'), uBtn = document.getElementById('user-menu-btn');
        if (um && udd && !um.contains(e.target)) { udd.classList.remove('open'); if (uBtn) uBtn.setAttribute('aria-expanded', 'false'); }
        var nm = document.querySelector('.notif-menu'), ndd = document.getElementById('notif-dropdown'), nBtn = document.getElementById('notif-menu-btn');
        if (nm && ndd && !nm.contains(e.target)) { ndd.classList.remove('open'); if (nBtn) nBtn.setAttribute('aria-expanded', 'false'); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            toggleSidebar(false);
            var ndd = document.getElementById('notif-dropdown'), nBtn = document.getElementById('notif-menu-btn');
            if (ndd) ndd.classList.remove('open');
            if (nBtn) nBtn.setAttribute('aria-expanded', 'false');
            var udd = document.getElementById('user-dropdown'), uBtn = document.getElementById('user-menu-btn');
            if (udd) udd.classList.remove('open');
            if (uBtn) uBtn.setAttribute('aria-expanded', 'false');
        }
    });

    // Idle Timeout Guard (Admin selalu terkena idle timeout 15 menit meski Remember Me dicentang)
    (function () {
        var isPersistent = <?= json_encode($user['role'] !== 'admin' && (bool) Session::get('session_persistent', false)) ?>;
        var idleMs = <?= (int) $idleMinutes ?> * 60 * 1000;
        var warnBeforeMs = Math.min(60000, Math.floor(idleMs / 2));
        var lastAct = Date.now(), lastPing = Date.now(), warningShown = false, loggingOut = false;
        var modalEl = document.getElementById('session-expiry-modal');
        var countEl = document.getElementById('session-expiry-countdown');

        function doLogout(reason) {
            if (loggingOut) return;
            loggingOut = true;
            document.getElementById('auto-logout-reason').value = reason || 'idle';
            document.getElementById('auto-logout-form').submit();
        }
        function pingKeepalive() {
            lastPing = Date.now();
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            fetch('<?= e(route('session.keepalive')) ?>', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (r.status === 401) window.location.href = '<?= e(route('login')) ?>'; })
                .catch(function () {});
        }
        function resetAct() {
            if (!warningShown) {
                lastAct = Date.now();
                if (!isPersistent && Date.now() - lastPing > 240000) pingKeepalive();
            }
        }
        ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(function (ev) {
            window.addEventListener(ev, resetAct, { passive: true });
        });
        document.getElementById('session-continue-btn')?.addEventListener('click', function () {
            warningShown = false; lastAct = Date.now();
            if (modalEl) modalEl.setAttribute('hidden', '');
            pingKeepalive();
        });
        document.getElementById('session-logout-now-btn')?.addEventListener('click', function () { doLogout('idle'); });

        if (!isPersistent) {
            setInterval(function () {
                if (loggingOut) return;
                var rem = idleMs - (Date.now() - lastAct);
                if (rem <= 0) { doLogout('idle'); return; }
                if (rem <= warnBeforeMs) {
                    warningShown = true;
                    if (modalEl) modalEl.removeAttribute('hidden');
                    if (countEl) countEl.textContent = Math.max(1, Math.ceil(rem / 1000)) + ' detik';
                }
            }, 1000);
        }
    })();
</script>
<?= View::stack('scripts') ?>
</body>
</html>
