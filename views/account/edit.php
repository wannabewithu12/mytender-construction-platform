<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Pengaturan Akun');
View::startSection('page-title', 'Pengaturan Akun & Keamanan');
View::startSection('page-subtitle', 'Kelola profil, kata sandi, preferensi notifikasi, dan perangkat login aktif');
View::startSection('content');
?>
<div class="cards-2">
    <div class="card card-body">
        <h3 class="card-title">Profil Akun</h3>
        <form method="POST" action="<?= e(route('account.update')) ?>">
            <?= csrf_field() . method_field('PUT') ?>
            <div class="field">
                <label>Nama Lengkap</label>
                <input name="name" type="text" class="input <?= has_error('name') ? 'is-invalid' : '' ?>" value="<?= e(old('name', $user['name'])) ?>" required>
                <?php if ($err = error_msg('name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label>Email</label>
                <input type="email" class="input" value="<?= e($user['email']) ?>" disabled>
            </div>
            <div class="field">
                <label>Nomor WhatsApp</label>
                <input name="phone" type="text" class="input <?= has_error('phone') ? 'is-invalid' : '' ?>" value="<?= e(old('phone', $user['phone'] ?? '')) ?>" placeholder="081234567890 atau 6281234567890">
                <?php if ($err = error_msg('phone')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <?php if ($user['role'] === 'client'): ?>
                <div class="field">
                    <label>Nama Perusahaan (opsional)</label>
                    <input name="company_name" type="text" class="input <?= has_error('company_name') ? 'is-invalid' : '' ?>" value="<?= e(old('company_name', $clientProfile['company_name'] ?? '')) ?>">
                    <?php if ($err = error_msg('company_name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label>Alamat</label>
                    <textarea name="address" class="textarea <?= has_error('address') ? 'is-invalid' : '' ?>" style="min-height:68px;"><?= e(old('address', $clientProfile['address'] ?? '')) ?></textarea>
                    <?php if ($err = error_msg('address')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="field">
                <label>Preferensi Notifikasi</label>
                <div class="checkbox-row">
                    <label class="checkbox">
                        <input type="checkbox" name="email_notification_enabled" value="1" <?= !empty($user['email_notification_enabled']) ? 'checked' : '' ?>>
                        <span>Notifikasi Email</span>
                    </label>
                    <label class="checkbox">
                        <input type="checkbox" name="wa_notification_enabled" value="1" <?= !empty($user['wa_notification_enabled']) ? 'checked' : '' ?>>
                        <span>Notifikasi WhatsApp</span>
                    </label>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
        </form>
    </div>

    <div class="card card-body">
        <h3 class="card-title">Ubah Kata Sandi</h3>
        <form method="POST" action="<?= e(route('account.password')) ?>">
            <?= csrf_field() . method_field('PUT') ?>
            <div class="field">
                <label for="acc-cur-pw">Kata Sandi Saat Ini</label>
                <div class="input-group">
                    <input id="acc-cur-pw" name="current_password" type="password" class="input <?= has_error('current_password') ? 'is-invalid' : '' ?>" autocomplete="current-password" required>
                    <button type="button" class="input-addon" onclick="togglePassword('acc-cur-pw', this)" aria-label="Tampilkan kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
                </div>
                <?php if ($err = error_msg('current_password')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="acc-new-pw">Kata Sandi Baru (min. 8 karakter)</label>
                <div class="input-group">
                    <input id="acc-new-pw" name="password" type="password" class="input <?= has_error('password') ? 'is-invalid' : '' ?>" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="input-addon" onclick="togglePassword('acc-new-pw', this)" aria-label="Tampilkan kata sandi baru"><?= icon_svg('eye', 16, 16) ?></button>
                </div>
                <?php if ($err = error_msg('password')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label for="acc-conf-pw">Konfirmasi Kata Sandi Baru</label>
                <div class="input-group">
                    <input id="acc-conf-pw" name="password_confirmation" type="password" class="input <?= has_error('password_confirmation') ? 'is-invalid' : '' ?>" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="input-addon" onclick="togglePassword('acc-conf-pw', this)" aria-label="Tampilkan konfirmasi kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
                </div>
                <?php if ($err = error_msg('password_confirmation')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <button type="submit" class="btn btn-outline btn-sm">Perbarui Kata Sandi</button>
        </form>
    </div>
</div>

<div class="card" id="perangkat-aktif" style="margin-top:1.25rem;">
    <div class="card-header">
        <div>
            <h3>Perangkat &amp; Sesi Login Aktif</h3>
            <p class="small muted">Pantau dan akhiri sesi login dari perangkat yang tidak dikenal</p>
        </div>
        <form method="POST" action="<?= e(route('account.devices.revoke-others')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline btn-sm">Keluar dari Semua Perangkat Lain</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table table--mobile-cards">
            <thead>
                <tr>
                    <th>Perangkat</th>
                    <th>IP Address</th>
                    <th>Login / Aktif Terakhir</th>
                    <th>Status</th>
                    <th class="right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($devices as $dev): ?>
                    <?php $isCurrent = $dev['session_token'] === $currentToken && empty($dev['logged_out_at']); ?>
                    <tr>
                        <td>
                            <div class="cell-title"><?= e($dev['device_name']) ?></div>
                            <div class="cell-sub"><?= e(ucfirst((string) $dev['device_type'])) ?> &middot; <?= e($dev['os_name'] ?? '-') ?></div>
                        </td>
                        <td class="mono small" data-label="IP Address"><?= e($dev['ip_address'] ?? '-') ?></td>
                        <td class="small" data-label="Aktif Terakhir"><?= e(tgl($dev['last_active_at'] ?? $dev['logged_in_at'], true)) ?></td>
                        <td data-label="Status">
                            <?php if ($isCurrent): ?>
                                <span class="badge badge-emerald">Perangkat Ini</span>
                            <?php elseif (empty($dev['logged_out_at'])): ?>
                                <span class="badge badge-navy">Aktif</span>
                            <?php else: ?>
                                <span class="badge badge-slate">Keluar</span>
                            <?php endif; ?>
                        </td>
                        <td class="right" data-label="Aksi">
                            <?php if (empty($dev['logged_out_at'])): ?>
                                <form method="POST" action="<?= e(route('account.devices.revoke', $dev['id'])) ?>" style="display:inline;"<?= $isCurrent ? ' onsubmit="return confirm(\'Anda akan keluar dari sesi pada perangkat ini. Lanjutkan?\')"' : '' ?>>
                                    <?= csrf_field() . method_field('DELETE') ?>
                                    <button type="submit" class="btn btn-outline-rose btn-sm"><?= $isCurrent ? 'Keluar Sesi Ini' : 'Keluarkan' ?></button>
                                </form>
                            <?php else: ?>
                                <span class="muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php View::endSection(); ?>
