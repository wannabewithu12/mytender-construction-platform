<?php
use Core\Auth;
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Manajemen Pengguna');
View::startSection('page-title', 'Manajemen Pengguna & Moderasi Akun');
View::startSection('page-subtitle', 'Lihat seluruh pengguna terdaftar (Klien, Kontraktor, Admin) dan blokir akun yang melanggar Ketentuan Penggunaan');
View::startSection('content');
$meId = (int) Auth::id();
?>
<section class="stats">
    <?= stat_card('Total Pengguna', (string) $counts['total'], 'Seluruh akun aktif & diblokir', 'navy', 'users') ?>
    <?= stat_card('Pemilik Proyek (Klien)', (string) $counts['client'], 'Role client', 'emerald', 'user') ?>
    <?= stat_card('Kontraktor', (string) $counts['contractor'], 'Role contractor', 'violet', 'briefcase') ?>
    <?= stat_card('Akun Diblokir (Banned)', (string) $counts['banned'], 'Sesi dicabut otomatis', 'rose', 'shield') ?>
</section>

<form method="GET" action="<?= e(route('admin.users.index')) ?>" class="filter-bar">
    <input type="search" name="q" class="input" value="<?= e($q) ?>" placeholder="Cari nama, email, atau nomor HP...">
    <select name="role" class="select" style="flex:0 1 170px;">
        <option value="all" <?= $role === 'all' ? 'selected' : '' ?>>Semua Role</option>
        <option value="client" <?= $role === 'client' ? 'selected' : '' ?>>Klien</option>
        <option value="contractor" <?= $role === 'contractor' ? 'selected' : '' ?>>Kontraktor</option>
        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
    </select>
    <select name="status" class="select" style="flex:0 1 160px;">
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua Status</option>
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="banned" <?= $status === 'banned' ? 'selected' : '' ?>>Diblokir (Banned)</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <a href="<?= e(route('admin.users.index')) ?>" class="btn btn-outline btn-sm">Reset</a>
</form>

<div class="card">
    <div class="card-header"><h3>Daftar Pengguna (<?= count($users) ?>)</h3></div>
    <?php if (empty($users)): ?>
        <div class="card-empty">Tidak ditemukan pengguna yang cocok dengan filter.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Nama &amp; Kontak</th>
                        <th>Role &amp; Perusahaan</th>
                        <th>Terdaftar</th>
                        <th>Status Akun</th>
                        <th class="right">Tindakan Admin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php $isBanned = empty($u['is_active']) || !empty($u['banned_at']); ?>
                        <tr>
                            <td>
                                <div class="cell-title"><?= e($u['name']) ?><?= (int) $u['id'] === $meId ? ' <span class="badge badge-sky">Anda</span>' : '' ?></div>
                                <div class="cell-sub"><?= e($u['email']) ?> &middot; <?= e($u['phone'] ?: '-') ?></div>
                            </td>
                            <td class="small" data-label="Role">
                                <span class="badge <?= $u['role'] === 'admin' ? 'badge-violet' : ($u['role'] === 'contractor' ? 'badge-amber' : 'badge-sky') ?>"><?= e(strtoupper((string) $u['role'])) ?></span>
                                <?php if (!empty($u['company_name'])): ?>
                                    <div class="cell-sub"><?= e($u['company_name']) ?> (<?= e($u['verification_status']) ?>)</div>
                                <?php endif; ?>
                            </td>
                            <td class="small" data-label="Terdaftar"><?= e(tgl($u['created_at'])) ?></td>
                            <td data-label="Status">
                                <?php if ($isBanned): ?>
                                    <span class="badge badge-rose">Diblokir (Banned)</span>
                                    <?php if (!empty($u['ban_reason'])): ?>
                                        <div class="cell-sub" style="color:var(--rose);max-width:220px;">Alasan: <?= e($u['ban_reason']) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge badge-emerald">Aktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="right" data-label="Tindakan" style="min-width:240px;">
                                <?php if ((int) $u['id'] === $meId): ?>
                                    <span class="small muted">Akun Anda sendiri</span>
                                <?php elseif ((string) $u['role'] === 'admin'): ?>
                                    <span class="small muted">Akun Administrator</span>
                                <?php elseif ($isBanned): ?>
                                    <form method="POST" action="<?= e(route('admin.users.toggle', $u['id'])) ?>" style="margin:0;">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="btn btn-outline-emerald btn-sm">Cabut Blokir (Unban)</button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" action="<?= e(route('admin.users.toggle', $u['id'])) ?>" onsubmit="return confirm('Blokir (ban) pengguna ini dan cabut seluruh sesinya?');" class="inline-actions inline-actions--end" style="margin:0;">
                                        <?= csrf_field() ?>
                                        <input type="text" name="ban_reason" class="input input-sm" style="max-width:160px;" placeholder="Alasan ban..." required>
                                        <button type="submit" class="btn btn-outline-rose btn-sm">Ban</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
