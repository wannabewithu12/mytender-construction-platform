<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', 'Reset Kata Sandi');
View::startSection('content');
?>
    <h1>Buat Kata Sandi Baru</h1>
    <p class="sub">Masukkan kata sandi baru minimal 8 karakter untuk mengamankan akun Anda.</p>

    <form method="POST" action="<?= e(route('password.update')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" class="input <?= has_error('email') ? 'is-invalid' : '' ?>" value="<?= e(old('email', $email)) ?>" required>
            <?php if ($err = error_msg('email')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <div class="field">
            <label for="password">Kata Sandi Baru (min. 8 karakter)</label>
            <div class="input-group">
                <input id="password" name="password" type="password" class="input <?= has_error('password') ? 'is-invalid' : '' ?>" minlength="8" autocomplete="new-password" required>
                <button type="button" class="input-addon" onclick="togglePassword('password', this)" aria-label="Tampilkan kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
            </div>
            <?php if ($err = error_msg('password')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <div class="field">
            <label for="password_confirmation">Konfirmasi Kata Sandi Baru</label>
            <div class="input-group">
                <input id="password_confirmation" name="password_confirmation" type="password" class="input <?= has_error('password_confirmation') ? 'is-invalid' : '' ?>" minlength="8" autocomplete="new-password" required>
                <button type="button" class="input-addon" onclick="togglePassword('password_confirmation', this)" aria-label="Tampilkan konfirmasi kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
            </div>
            <?php if ($err = error_msg('password_confirmation')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Simpan Kata Sandi Baru</button>
    </form>
<?php View::endSection(); ?>
