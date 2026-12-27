<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Kalkulator Estimasi Biaya Konstruksi');
View::startSection('content');
?>
<div class="page-head">
    <div>
        <h2>Kalkulator Estimasi Biaya Konstruksi</h2>
        <p>Hitung perkiraan anggaran bangunan berdasarkan spesialisasi, luas (m&sup2;), lantai, provinsi, dan kelas material</p>
    </div>
</div>

<div class="grid-main">
    <form method="GET" action="<?= e(route('public.calculator')) ?>" class="card card-body">
        <input type="hidden" name="hitung" value="1">
        <div class="field">
            <label>Jenis Spesialisasi Pekerjaan</label>
            <select name="specialization_id" class="select">
                <?php foreach ($specializations as $sp): ?>
                    <option value="<?= (int) $sp['id'] ?>" <?= (int) $specId === (int) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label>Provinsi Lokasi (opsional, default tarif nasional)</label>
            <select name="province_id" class="select">
                <option value="">Tarif Nasional (Rata-rata Indonesia)</option>
                <?php foreach ($provinces as $pr): ?>
                    <option value="<?= e($pr['id']) ?>" <?= $provId === (string) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="grid-2">
            <div class="field">
                <label>Luas Bangunan per Lantai (m&sup2;)</label>
                <input name="area_m2" type="number" min="10" max="50000" step="1" class="input" value="<?= e((string) $areaM2) ?>" required>
            </div>
            <div class="field">
                <label>Jumlah Lantai</label>
                <input name="floors" type="number" min="1" max="30" class="input" value="<?= (int) $floors ?>" required>
            </div>
        </div>
        <div class="field">
            <label>Kelas Material</label>
            <select name="material_class" class="select">
                <option value="standard" <?= $material === 'standard' ? 'selected' : '' ?>>Standar (Ekonomis)</option>
                <option value="medium" <?= $material === 'medium' ? 'selected' : '' ?>>Menengah (Medium)</option>
                <option value="luxury" <?= $material === 'luxury' ? 'selected' : '' ?>>Premium (Luxury)</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">Hitung Estimasi Biaya</button>
    </form>

    <div class="stack">
        <div class="card card-body">
            <div class="small muted">Estimasi Total Anggaran (termasuk kontingensi <?= (int) $result['contingency_percent'] ?>%)</div>
            <div style="font-size:2rem;font-weight:800;color:var(--brand);margin:.3rem 0;"><?= e(rupiah($result['estimated_total'])) ?></div>
            <div class="small muted">Rentang realistis: <strong><?= e(rupiah($result['min_range'])) ?></strong> &ndash; <strong><?= e(rupiah($result['max_range'])) ?></strong></div>
            <div class="small muted" style="margin-top:.35rem;">Tarif acuan: <?= e(rupiah($result['rate_per_m2'])) ?>/m&sup2; &middot; Total luas: <?= e(number_format($areaM2 * $floors, 0, ',', '.')) ?> m&sup2; &middot; Faktor lantai: <?= e((string) $result['effective_factor']) ?>&times;</div>

            <div class="table-wrap" style="margin-top:1rem;">
                <table class="table table--compact">
                    <thead><tr><th>Kategori Pekerjaan</th><th class="right">Porsi</th><th class="right">Estimasi Biaya</th></tr></thead>
                    <tbody>
                        <?php foreach ($result['breakdown'] as $row): ?>
                            <tr>
                                <td><?= e($row['label']) ?></td>
                                <td class="right"><?= (int) $row['percent'] ?>%</td>
                                <td class="right num"><?= e(rupiah($row['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background:var(--bg-elevated);">
                            <td><strong>Subtotal Biaya Dasar Konstruksi</strong></td>
                            <td class="right"><strong>100%</strong></td>
                            <td class="right num"><strong><?= e(rupiah($result['base_cost'])) ?></strong></td>
                        </tr>
                        <tr>
                            <td>Kontingensi Tak Terduga (+<?= (int) $result['contingency_percent'] ?>%)</td>
                            <td class="right">+<?= (int) $result['contingency_percent'] ?>%</td>
                            <td class="right num"><?= e(rupiah($result['contingency_cost'])) ?></td>
                        </tr>
                        <tr style="background:var(--brand-soft);">
                            <td><strong>Total Estimasi Anggaran</strong></td>
                            <td class="right"></td>
                            <td class="right num"><strong style="color:var(--brand);"><?= e(rupiah($result['estimated_total'])) ?></strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:1rem;">
                <?php if (auth_check() && auth_user()['role'] === 'client'): ?>
                    <a href="<?= e(route('klien.projects.create', array_filter([
                        'budget'            => (int) round($result['estimated_total']),
                        'area'              => round($areaM2 * $floors, 2),
                        'floors'            => $floors,
                        'material'          => $material,
                        'specialization_id' => $specId,
                        'province_id'       => $provId !== '' ? $provId : null,
                    ], static fn ($v) => $v !== null && $v !== ''))) ?>" class="btn btn-primary btn-sm">Gunakan Estimasi Ini untuk Buat Tender &rarr;</a>
                <?php else: ?>
                    <a href="<?= e(route('register', ['role' => 'client'])) ?>" class="btn btn-primary btn-sm">Daftar Klien &amp; Buat Tender dari Estimasi Ini &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php View::endSection(); ?>
