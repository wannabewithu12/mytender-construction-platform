<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', 'Lupa Kata Sandi');
View::startSection('content');
?>
    <h1>Lupa Kata Sandi</h1>
    <p class="sub">Masukkan email terdaftar untuk menerima tautan pemulihan kata sandi.</p>

    <form method="POST" action="<?= e(route('password.email')) ?>">
        <?= csrf_field() ?>
        <div class="field">
            <label for="email">Email Terdaftar</label>
            <input id="email" name="email" type="email" class="input <?= has_error('email') ? 'is-invalid' : '' ?>" value="<?= e(old('email')) ?>" placeholder="nama@perusahaan.co.id" required autofocus>
            <?php if ($err = error_msg('email')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Kirim Tautan Reset</button>
    </form>

    <p class="auth-foot">
        <a href="<?= e(route('login')) ?>" style="font-weight:600;">&larr; Kembali ke Login</a>
    </p>
<?php View::endSection(); ?>
