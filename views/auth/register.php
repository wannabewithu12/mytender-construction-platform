<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', 'Daftar Akun');
View::startSection('card-class', 'wide');
View::startSection('content');
$googleConfigured = (new \App\Services\GoogleAuthService())->isConfigured();
$selectedRole = old('role', $defaultRole ?? 'client');
$selectedClientType = old('client_type', 'individual');
$selectedEntity = old('business_entity', 'PT');
?>
    <h1><?= e(__('ui.auth.register_title')) ?></h1>
    <p class="sub"><?= e(__('ui.auth.register_sub')) ?></p>

    <?php if ($googleConfigured): ?>
        <a id="google-register-link" data-base-url="<?= e(route('auth.google.redirect')) ?>" href="<?= e(route('auth.google.redirect', ['role' => $selectedRole])) ?>" class="btn btn-outline btn-block" style="display:flex;align-items:center;justify-content:center;gap:.6rem;font-weight:600;margin-bottom:1rem;">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.3h6.44a5.5 5.5 0 0 1-2.39 3.61v3h3.87c2.26-2.08 3.57-5.15 3.57-8.64z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.93-2.91l-3.87-3c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.71-4.95H1.29v3.09A12 12 0 0 0 12 24z"/>
                <path fill="#FBBC05" d="M5.29 14.29A7.2 7.2 0 0 1 4.91 12c0-.79.14-1.56.38-2.29V6.62H1.29A12 12 0 0 0 0 12c0 1.94.46 3.77 1.29 5.38l4-3.09z"/>
                <path fill="#EA4335" d="M12 4.76c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.95 1.19 15.24 0 12 0A12 12 0 0 0 1.29 6.62l4 3.09C6.23 6.87 8.88 4.76 12 4.76z"/>
            </svg>
            <span>Daftar Cepat dengan Google</span>
        </a>
        <div class="divider">atau daftar dengan email</div>
    <?php endif; ?>

    <form method="POST" action="<?= e(route('register.store')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="role-picker" role="radiogroup" aria-label="Pilih peran akun">
            <div class="role-option">
                <input type="radio" id="role-client" name="role" value="client" <?= $selectedRole === 'client' ? 'checked' : '' ?> onchange="syncRoleFields()">
                <label for="role-client">
                    <strong><?= e(__('ui.auth.role_client')) ?></strong>
                    <span><?= e(__('ui.auth.role_client_desc')) ?></span>
                </label>
            </div>
            <div class="role-option">
                <input type="radio" id="role-contractor" name="role" value="contractor" <?= $selectedRole === 'contractor' ? 'checked' : '' ?> onchange="syncRoleFields()">
                <label for="role-contractor">
                    <strong><?= e(__('ui.auth.role_contractor')) ?></strong>
                    <span><?= e(__('ui.auth.role_contractor_desc')) ?></span>
                </label>
            </div>
        </div>
        <?php if ($err = error_msg('role')): ?>
            <p class="field-error" style="margin:-.75rem 0 1rem;"><?= e($err) ?></p>
        <?php endif; ?>

        <div class="grid-2">
            <div class="field">
                <label for="name"><?= e(__('ui.auth.full_name')) ?></label>
                <input id="name" name="name" type="text" class="input <?= has_error('name') ? 'is-invalid' : '' ?>" value="<?= e(old('name')) ?>" placeholder="<?= e(__('ui.auth.full_name')) ?>" required>
                <?php if ($err = error_msg('name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>

            <div class="field">
                <label for="phone"><?= e(__('ui.auth.whatsapp')) ?></label>
                <input id="phone" name="phone" type="tel" class="input <?= has_error('phone') ? 'is-invalid' : '' ?>" value="<?= e(old('phone')) ?>" placeholder="081234567890">
                <?php if ($err = error_msg('phone')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
        </div>

        <div class="field">
            <label for="email"><?= e(__('ui.auth.email')) ?></label>
            <input id="email" name="email" type="email" class="input <?= has_error('email') ? 'is-invalid' : '' ?>" value="<?= e(old('email')) ?>" placeholder="nama@email.com" autocomplete="email" required>
            <?php if ($err = error_msg('email')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>

        <div id="section-client" class="grid-2">
            <div class="field">
                <label for="client_type"><?= e(__('ui.auth.client_type')) ?></label>
                <select id="client_type" name="client_type" class="select <?= has_error('client_type') ? 'is-invalid' : '' ?>" onchange="syncClientType()">
                    <option value="individual" <?= $selectedClientType === 'individual' ? 'selected' : '' ?>><?= e(__('ui.auth.individual')) ?></option>
                    <option value="company" <?= $selectedClientType === 'company' ? 'selected' : '' ?>><?= e(__('ui.auth.company')) ?></option>
                </select>
                <?php if ($err = error_msg('client_type')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>

            <div class="field" id="wrap-client-company">
                <label for="client_company_name"><?= e(__('ui.auth.company_name')) ?></label>
                <input id="client_company_name" name="client_company_name" type="text" class="input <?= has_error('client_company_name') ? 'is-invalid' : '' ?>" value="<?= e(old('client_company_name')) ?>" placeholder="PT / CV">
                <?php if ($err = error_msg('client_company_name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
        </div>

        <div id="section-contractor" class="grid-2" style="display:none;">
            <div class="field">
                <label for="business_entity"><?= e(__('ui.auth.business_entity')) ?></label>
                <select id="business_entity" name="business_entity" class="select <?= has_error('business_entity') ? 'is-invalid' : '' ?>">
                    <?php foreach (['PT', 'CV', 'UD', 'Koperasi', 'Perorangan'] as $entity): ?>
                        <option value="<?= e($entity) ?>" <?= $selectedEntity === $entity ? 'selected' : '' ?>><?= e($entity) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($err = error_msg('business_entity')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>

            <div class="field">
                <label for="company_name"><?= e(__('ui.auth.contractor_company')) ?></label>
                <input id="company_name" name="company_name" type="text" class="input <?= has_error('company_name') ? 'is-invalid' : '' ?>" value="<?= e(old('company_name')) ?>" placeholder="PT Karya Mandiri">
                <?php if ($err = error_msg('company_name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
        </div>

        <div class="grid-2">
            <div class="field">
                <label for="password"><?= e(__('ui.auth.password')) ?></label>
                <div class="input-group">
                    <input id="password" name="password" type="password" class="input <?= has_error('password') ? 'is-invalid' : '' ?>" placeholder="<?= e(__('ui.auth.password')) ?>" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="input-addon" onclick="togglePassword('password', this)" aria-label="Tampilkan kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
                </div>
                <?php if ($err = error_msg('password')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>

            <div class="field">
                <label for="password_confirmation"><?= e(__('ui.auth.password_confirm')) ?></label>
                <div class="input-group">
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" placeholder="<?= e(__('ui.auth.password_confirm')) ?>" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="input-addon" onclick="togglePassword('password_confirmation', this)" aria-label="Tampilkan konfirmasi kata sandi"><?= icon_svg('eye', 16, 16) ?></button>
                </div>
            </div>
        </div>

        <div class="field" style="margin-top:.25rem;">
            <div class="checkbox" style="align-items:flex-start;">
                <input type="checkbox" id="terms-check" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?> required style="margin-top:.2rem;">
                <label for="terms-check" style="cursor:pointer;line-height:1.45;">
                    <?= e(__('ui.auth.agree_prefix')) ?>
                    <a href="<?= e(route('public.terms')) ?>" target="_blank" rel="noopener noreferrer" class="terms-link"><?= e(__('ui.auth.terms_link')) ?></a>
                    <?= e(__('ui.auth.and')) ?>
                    <a href="<?= e(route('public.transparency')) ?>" target="_blank" rel="noopener noreferrer" class="terms-link"><?= e(__('ui.auth.escrow_link')) ?></a><?= e(__('ui.auth.agree_suffix')) ?>
                </label>
            </div>
            <?php if ($err = error_msg('terms')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary btn-block"><?= e(__('ui.auth.register_btn')) ?></button>
    </form>

    <p class="auth-foot">
        <?= e(__('ui.auth.have_account')) ?> <a href="<?= e(route('login')) ?>" style="font-weight:600;"><?= e(__('ui.auth.login_here')) ?></a>
    </p>
<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script>
    function syncRoleFields() {
        var isContractor = document.getElementById('role-contractor').checked;
        document.getElementById('section-client').style.display = isContractor ? 'none' : 'grid';
        document.getElementById('section-contractor').style.display = isContractor ? 'grid' : 'none';
        var gLink = document.getElementById('google-register-link');
        if (gLink && gLink.dataset.baseUrl) {
            gLink.href = gLink.dataset.baseUrl + '?role=' + (isContractor ? 'contractor' : 'client');
        }
        syncClientType();
    }
    function syncClientType() {
        var type = document.getElementById('client_type').value;
        var wrap = document.getElementById('wrap-client-company');
        wrap.style.opacity = type === 'company' ? '1' : '.45';
        document.getElementById('client_company_name').disabled = type !== 'company';
    }
    syncRoleFields();
</script>
<?php View::endPush(); ?>
