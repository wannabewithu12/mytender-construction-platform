<?php
use Core\View;

View::extend('layouts.guest');
View::startSection('title', 'Verifikasi OTP Login');
View::startSection('content');
?>
    <h1>Verifikasi OTP Login</h1>
    <p class="sub">
        Masukkan 6 digit kode OTP yang telah dikirim ke <strong><?= e($maskedEmail) ?></strong>
        (login via <?= e($methodLabel) ?>).
    </p>

    <form method="POST" action="<?= e(route('login.otp.verify')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="field">
            <label for="otp">Kode OTP (6 Digit)</label>
            <input
                id="otp"
                name="otp"
                type="text"
                inputmode="numeric"
                pattern="[0-9]{6}"
                maxlength="6"
                class="input mono <?= has_error('otp') ? 'is-invalid' : '' ?>"
                placeholder="000000"
                autocomplete="one-time-code"
                style="text-align:center;font-size:1.5rem;font-weight:800;letter-spacing:.45rem;"
                required
                autofocus
            >
            <?php if ($err = error_msg('otp')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            <span class="small muted" id="otp-expire-hint" style="display:block;margin-top:.35rem;">
                Berlaku selama <strong id="otp-timer"></strong>.
            </span>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Verifikasi &amp; Masuk</button>
    </form>

    <form method="POST" action="<?= e(route('login.otp.resend')) ?>" style="margin-top:.75rem;">
        <?= csrf_field() ?>
        <button type="submit" id="otp-resend-btn" class="btn btn-outline btn-block" <?= $resendWaitSec > 0 ? 'disabled' : '' ?>>
            <?= $resendWaitSec > 0 ? 'Kirim Ulang OTP (' . (int) $resendWaitSec . 'd)' : 'Kirim Ulang Kode OTP' ?>
        </button>
    </form>

    <p class="auth-foot">
        Bukan akun Anda? <a href="<?= e(route('login')) ?>" style="font-weight:600;">Kembali ke halaman login</a>
    </p>

    <script>
        (function () {
            var otpIn = document.getElementById('otp');
            if (otpIn) {
                otpIn.addEventListener('input', function () {
                    this.value = this.value.replace(/\D+/g, '').slice(0, 6);
                });
            }

            var expSec = <?= (int) $remainingSec ?>;
            var timerEl = document.getElementById('otp-timer');
            var hintEl = document.getElementById('otp-expire-hint');
            function fmtTime(s) {
                var m = Math.floor(s / 60), r = s % 60;
                return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
            }
            function tickExp() {
                if (!timerEl) return;
                if (expSec <= 0) {
                    if (hintEl) hintEl.innerHTML = '<span style="color:var(--rose);font-weight:600;">Kode OTP sudah kedaluwarsa. Klik Kirim Ulang atau login kembali.</span>';
                    return;
                }
                timerEl.textContent = fmtTime(expSec);
                expSec--;
                setTimeout(tickExp, 1000);
            }
            tickExp();

            var waitSec = <?= (int) $resendWaitSec ?>;
            var resendBtn = document.getElementById('otp-resend-btn');
            function tickResend() {
                if (!resendBtn) return;
                if (waitSec <= 0) {
                    resendBtn.disabled = false;
                    resendBtn.textContent = 'Kirim Ulang Kode OTP';
                    return;
                }
                resendBtn.disabled = true;
                resendBtn.textContent = 'Kirim Ulang OTP (' + waitSec + 'd)';
                waitSec--;
                setTimeout(tickResend, 1000);
            }
            if (waitSec > 0) tickResend();
        })();
    </script>
<?php View::endSection(); ?>
