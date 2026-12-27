<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', 'Lengkapi Pendaftaran Google');
View::startSection('card-class', 'wide');
View::startSection('content');
$curRole = old('role', $defaultRole ?? 'client');
?>
    <h1>Lengkapi Akun Google Anda</h1>
    <p class="sub">Email Google terverifikasi: <strong><?= e($pending['email']) ?></strong></p>

    <form method="POST" action="<?= e(route('auth.google.complete.store')) ?>">
        <?= csrf_field() ?>
        <div class="role-picker" role="radiogroup" aria-label="Pilih peran akun">
            <div class="role-option">
                <input type="radio" id="g-role-client" name="role" value="client" <?= $curRole === 'client' ? 'checked' : '' ?>>
                <label for="g-role-client">
                    <strong><?= e(__('ui.auth.role_client')) ?></strong>
                    <span><?= e(__('ui.auth.role_client_desc')) ?></span>
                </label>
            </div>
            <div class="role-option">
                <input type="radio" id="g-role-contractor" name="role" value="contractor" <?= $curRole === 'contractor' ? 'checked' : '' ?>>
                <label for="g-role-contractor">
                    <strong><?= e(__('ui.auth.role_contractor')) ?></strong>
                    <span><?= e(__('ui.auth.role_contractor_desc')) ?></span>
                </label>
            </div>
        </div>
        <div class="field">
            <label for="name">Nama Lengkap</label>
            <input id="name" name="name" type="text" class="input <?= has_error('name') ? 'is-invalid' : '' ?>" value="<?= e(old('name', $pending['name'])) ?>" required>
            <?php if ($err = error_msg('name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <div class="field">
            <label for="company_name">Nama Perusahaan (wajib untuk Kontraktor)</label>
            <input id="company_name" name="company_name" type="text" class="input <?= has_error('company_name') ? 'is-invalid' : '' ?>" value="<?= e(old('company_name')) ?>" placeholder="PT / CV">
            <?php if ($err = error_msg('company_name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <div class="field">
            <label for="phone">No. WhatsApp (opsional)</label>
            <input id="phone" name="phone" type="text" class="input <?= has_error('phone') ? 'is-invalid' : '' ?>" value="<?= e(old('phone')) ?>" placeholder="081234567890 atau 6281234567890">
            <?php if ($err = error_msg('phone')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <div class="field">
            <div class="checkbox" style="align-items:flex-start;">
                <input type="checkbox" id="google-terms" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?> required style="margin-top:.2rem;">
                <label for="google-terms" style="cursor:pointer;line-height:1.45;">Saya menyetujui <a href="<?= e(route('public.terms')) ?>" target="_blank" rel="noopener noreferrer" class="terms-link">Ketentuan Penggunaan</a> dan <a href="<?= e(route('public.privacy')) ?>" target="_blank" rel="noopener noreferrer" class="terms-link">Kebijakan Privasi</a> MyTender.</label>
            </div>
            <?php if ($err = error_msg('terms')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Selesaikan Pendaftaran</button>
    </form>
<?php View::endSection(); ?>
