<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Pengaturan Platform');
View::startSection('page-title', 'Pengaturan Kebijakan Platform & Escrow');
View::startSection('page-subtitle', 'Parameter tarif biaya layanan, retensi pemeliharaan, dan batas waktu otomatis sistem');
View::startSection('page-actions');
?>
<a href="<?= e(route('admin.audit.index')) ?>" class="btn btn-outline btn-sm">Lihat Jejak Audit &rarr;</a>
<?php
View::endSection();
View::startSection('content');
$map = [];
foreach ($settings as $s) {
    $map[$s['key']] = $s['value'];
}
?>
<form method="POST" action="<?= e(route('admin.settings.update')) ?>" class="card" style="max-width:740px;">
    <?= csrf_field() ?>
    <?= method_field('PUT') ?>
    <div class="card-header"><h3>Parameter Keuangan &amp; Siklus Proyek</h3></div>
    <div class="card-body form-stack">
        <div class="grid-2" style="gap:1rem;">
            <div class="field">
                <label class="label">Biaya Layanan Platform (%)</label>
                <input type="number" step="0.1" min="0" max="20" name="platform_fee_percent" class="input" required value="<?= e($map['platform_fee_percent'] ?? '2.5') ?>">
                <span class="small muted">Dipotong saat pencairan termin (ALG-08). Default 2.5%.</span>
            </div>
            <div class="field">
                <label class="label">Persentase Dana Retensi (%)</label>
                <input type="number" step="0.1" min="0" max="10" name="retention_percent" class="input" required value="<?= e($map['retention_percent'] ?? '5') ?>">
                <span class="small muted">Ditahan dari termin akhir hingga BAST II. Default 5%.</span>
            </div>
            <div class="field">
                <label class="label">Masa Pemeliharaan / Retensi (Hari)</label>
                <input type="number" min="7" max="180" name="retention_days" class="input" required value="<?= e($map['retention_days'] ?? '90') ?>">
            </div>
            <div class="field">
                <label class="label">Jatuh Tempo Invoice Termin (Hari)</label>
                <input type="number" min="1" max="60" name="invoice_due_days" class="input" required value="<?= e($map['invoice_due_days'] ?? '7') ?>">
            </div>
            <div class="field">
                <label class="label">Pengingat Jatuh Tempo H-N (Hari)</label>
                <input type="number" min="1" max="14" name="reminder_days_before" class="input" required value="<?= e($map['reminder_days_before'] ?? '3') ?>">
            </div>
            <div class="field">
                <label class="label">Batas Respon Direct Booking (Jam)</label>
                <input type="number" min="12" max="168" name="booking_response_hours" class="input" required value="<?= e($map['booking_response_hours'] ?? '48') ?>">
            </div>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Simpan Kebijakan Platform</button>
        </div>
    </div>
</form>
<?php View::endSection(); ?>
