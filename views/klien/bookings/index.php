<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Direct Booking');
View::startSection('page-title', 'Direct Booking & Site Visit');
View::startSection('page-subtitle', 'Pesan jasa kontraktor terverifikasi secara langsung beserta penjadwalan survei lokasi');
View::startSection('content');
?>
<div class="grid-main">
    <div class="card card-body">
        <h3 style="font-size:15.5px;margin-bottom:1rem;">Ajukan Direct Booking Baru</h3>
        <form method="POST" action="<?= e(route('klien.bookings.store')) ?>" class="form-stack">
            <?= csrf_field() ?>
            <div class="field">
                <label>Pilih Kontraktor Terverifikasi</label>
                <select name="contractor_profile_id" class="select <?= has_error('contractor_profile_id') ? 'is-invalid' : '' ?>" required>
                    <option value="">— Pilih Kontraktor —</option>
                    <?php foreach ($contractors as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= ((int) old('contractor_profile_id', (string) $selectedContractor) === (int) $c['id']) ? 'selected' : '' ?>>
                            <?= e($c['company_name']) ?> (<?= e($c['business_entity']) ?> · &#9733; <?= number_format((float) $c['rating_avg'], 1) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($err = error_msg('contractor_profile_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label>Judul Kebutuhan Proyek</label>
                <input name="title" type="text" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" placeholder="Contoh: Renovasi Dapur & Kamar Mandi" required>
                <?php if ($err = error_msg('title')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Spesialisasi</label>
                    <select name="specialization_id" class="select <?= has_error('specialization_id') ? 'is-invalid' : '' ?>" required>
                        <?php foreach ($specializations as $sp): ?>
                            <option value="<?= (int) $sp['id'] ?>" <?= ((string) old('specialization_id', '') === (string) $sp['id']) ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err = error_msg('specialization_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="budget_ceiling">Estimasi Anggaran (Rp)</label>
                    <input id="budget_ceiling" name="budget_ceiling" type="text" inputmode="numeric" data-rupiah class="input <?= has_error('budget_ceiling') ? 'is-invalid' : '' ?>" value="<?= e(old('budget_ceiling')) ?>" placeholder="Contoh: 50.000.000" required>
                    <?php if ($err = error_msg('budget_ceiling')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="bk_province_id">Provinsi</label>
                    <select id="bk_province_id" name="province_id" class="select <?= has_error('province_id') ? 'is-invalid' : '' ?>" required onchange="filterBkRegencies()">
                        <option value="">— Pilih Provinsi —</option>
                        <?php foreach ($provinces as $pr): ?>
                            <option value="<?= e($pr['id']) ?>" <?= (string) old('province_id') === (string) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($err = error_msg('province_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="bk_regency_id">Kabupaten / Kota</label>
                    <select id="bk_regency_id" name="regency_id" class="select <?= has_error('regency_id') ? 'is-invalid' : '' ?>" required>
                        <option value="">— Pilih Kabupaten/Kota —</option>
                    </select>
                    <?php if ($err = error_msg('regency_id')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="field">
                <label>Alamat Lokasi Survei</label>
                <input name="address" type="text" class="input <?= has_error('address') ? 'is-invalid' : '' ?>" value="<?= e(old('address')) ?>" required>
                <?php if ($err = error_msg('address')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label>Jadwal Survei Lokasi (Site Visit)</label>
                <input name="survey_date" type="datetime-local" class="input <?= has_error('survey_date') ? 'is-invalid' : '' ?>" value="<?= e(old('survey_date', date('Y-m-d\T10:00', strtotime('+2 days')))) ?>" required>
                <?php if ($err = error_msg('survey_date')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label>Pesan &amp; Detail Kebutuhan (min. 10 karakter)</label>
                <textarea name="client_message" class="textarea <?= has_error('client_message') ? 'is-invalid' : '' ?>" style="min-height:80px;" required><?= e(old('client_message')) ?></textarea>
                <?php if ($err = error_msg('client_message')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Kirim Permintaan Direct Booking</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header"><h3>Riwayat Direct Booking (<?= count($bookings) ?>)</h3></div>
        <?php if (empty($bookings)): ?>
            <div class="card-empty">Belum ada permintaan Direct Booking.</div>
        <?php else: ?>
            <div class="stack" style="padding:1rem;gap:.75rem;">
                <?php foreach ($bookings as $bk): ?>
                    <div style="padding:.9rem;border:1px solid var(--border);border-radius:12px;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;">
                            <div>
                                <div class="mono small muted"><?= e($bk['booking_number']) ?></div>
                                <strong><?= e($bk['project_title']) ?></strong>
                                <div class="small muted">Kontraktor: <?= e($bk['company_name']) ?> &middot; Survei: <?= e(tgl($bk['survey_date'], true)) ?></div>
                            </div>
                            <?= status_badge((string) $bk['status'], 'booking') ?>
                        </div>
                        <?php if ($bk['status'] === 'quoted'): ?>
                            <div style="margin-top:.75rem;padding:.7rem;background:rgba(16,185,129,.08);border-radius:8px;">
                                <div class="small">Penawaran Kontraktor: <strong style="color:var(--emerald);"><?= e(rupiah($bk['quoted_price'])) ?></strong> (<?= (int) $bk['quoted_duration_days'] ?> hari)</div>
                                <?php if (!empty($bk['quotation_notes'])): ?><div class="small muted"><?= e($bk['quotation_notes']) ?></div><?php endif; ?>
                                <form method="POST" action="<?= e(route('klien.bookings.accept', $bk['id'])) ?>" style="display:flex;gap:.5rem;margin-top:.6rem;flex-wrap:wrap;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="expected_quoted_price" value="<?= e((string) $bk['quoted_price']) ?>">
                                    <input type="hidden" name="expected_quoted_at" value="<?= e((string) ($bk['quoted_at'] ?? '')) ?>">
                                    <select name="payment_scheme_id" class="select select-sm" style="flex:1;min-width:160px;">
                                        <?php foreach ($schemes as $sc): ?><option value="<?= (int) $sc['id'] ?>"><?= e($sc['name']) ?></option><?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Setujui &amp; Terbitkan SPK</button>
                                </form>
                            </div>
                        <?php elseif (!empty($bk['contract_number'])): ?>
                            <div style="margin-top:.65rem;">
                                <a href="<?= e(route('projects.room', $bk['project_code'])) ?>" class="btn btn-primary btn-sm">Buka Ruang Proyek (<?= e($bk['contract_number']) ?>)</a>
                            </div>
                        <?php elseif (!in_array($bk['status'], ['cancelled', 'declined', 'accepted', 'expired'], true)): ?>
                            <form method="POST" action="<?= e(route('klien.bookings.cancel', $bk['id'])) ?>" style="margin-top:.65rem;" onsubmit="return confirm('Batalkan Direct Booking ini?')">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-outline-rose btn-sm">Batalkan Booking</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script>
    var bkRegencies = <?= json_encode($regencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var oldBkRegency = <?= json_encode((string) old('regency_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    function filterBkRegencies() {
        var pid = document.getElementById('bk_province_id').value;
        var sel = document.getElementById('bk_regency_id');
        sel.innerHTML = '<option value="">— Pilih Kabupaten/Kota —</option>';
        bkRegencies.filter(function (r) { return String(r.province_id) === String(pid); }).forEach(function (r) {
            var opt = document.createElement('option'); opt.value = r.id; opt.textContent = r.name;
            if (String(r.id) === String(oldBkRegency)) opt.selected = true;
            sel.appendChild(opt);
        });
    }
    document.addEventListener('DOMContentLoaded', filterBkRegencies);
</script>
<?php View::endPush(); ?>
