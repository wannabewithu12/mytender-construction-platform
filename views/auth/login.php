<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', __('ui.auth.login_btn'));
View::startSection('content');
$googleConfigured = (new \App\Services\GoogleAuthService())->isConfigured();
?>
    <h1><?= e(__('ui.auth.login_title')) ?></h1>
    <p class="sub"><?= e(__('ui.auth.login_sub')) ?></p>

    <form method="POST" action="<?= e(route('login.store')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
            <label for="email"><?= e(__('ui.auth.email')) ?></label>
            <input
                id="email"
                name="email"
                type="email"
                class="input <?= has_error('email') ? 'is-invalid' : '' ?>"
                value="<?= e(old('email')) ?>"
                placeholder="nama@perusahaan.co.id"
                autocomplete="email"
                required
                autofocus
            >
            <?php if ($err = error_msg('email')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>

        <div class="field">
            <label for="password"><?= e(__('ui.auth.password')) ?></label>
            <div class="input-group">
                <input
                    id="password"
                    name="password"
                    type="password"
                    class="input <?= has_error('password') ? 'is-invalid' : '' ?>"
                    placeholder="<?= e(__('ui.auth.password')) ?>"
                    autocomplete="current-password"
                    required
                >
                <button type="button" class="input-addon" onclick="togglePassword('password', this)" aria-label="Tampilkan kata sandi">
                    <?= icon_svg('eye', 16, 16) ?>
                </button>
            </div>
            <?php if ($err = error_msg('password')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>

        <div class="row-between">
            <label class="checkbox">
                <input type="checkbox" name="remember" value="1" <?= old('remember') ? 'checked' : '' ?>>
                <span><?= e(__('ui.auth.remember_me')) ?></span>
            </label>
            <a href="<?= e(route('password.request')) ?>" class="small" style="font-weight:600;"><?= e(__('ui.auth.forgot_hint')) ?></a>
        </div>

        <button type="submit" class="btn btn-primary btn-block"><?= e(__('ui.auth.login_btn')) ?></button>
    </form>

    <?php if ($googleConfigured): ?>
        <div class="divider">atau</div>
        <a href="<?= e(route('auth.google.redirect')) ?>" class="btn btn-outline btn-block" style="display:flex;align-items:center;justify-content:center;gap:.6rem;font-weight:600;">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.3h6.44a5.5 5.5 0 0 1-2.39 3.61v3h3.87c2.26-2.08 3.57-5.15 3.57-8.64z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.93-2.91l-3.87-3c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.71-4.95H1.29v3.09A12 12 0 0 0 12 24z"/>
                <path fill="#FBBC05" d="M5.29 14.29A7.2 7.2 0 0 1 4.91 12c0-.79.14-1.56.38-2.29V6.62H1.29A12 12 0 0 0 0 12c0 1.94.46 3.77 1.29 5.38l4-3.09z"/>
                <path fill="#EA4335" d="M12 4.76c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.29 6.62l4 3.09C6.23 6.87 8.88 4.76 12 4.76z"/>
            </svg>
            <span>Masuk dengan Google</span>
        </a>
    <?php endif; ?>

    <p class="auth-foot">
        <?= e(__('ui.auth.no_account')) ?> <a href="<?= e(route('register')) ?>" style="font-weight:600;"><?= e(__('ui.auth.register_now')) ?></a>
    </p>
<?php View::endSection(); ?>
