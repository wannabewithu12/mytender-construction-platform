<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Portofolio & Katalog Jasa');
View::startSection('page-title', 'Portofolio Proyek & Katalog Jasa');
View::startSection('page-subtitle', 'Tampilkan rekam jejak proyek dan daftar paket jasa Anda di Direktori Kontraktor publik');
View::startSection('content');
?>
<div class="grid-2" style="gap:1.25rem;align-items:start;margin-bottom:1.5rem;">
    <form method="POST" action="<?= e(route('kontraktor.portfolio.store')) ?>" enctype="multipart/form-data" class="card">
        <?= csrf_field() ?>
        <div class="card-header"><div><h3>Tambah Portofolio Proyek</h3><p class="small muted">Proyek konstruksi yang pernah Anda selesaikan</p></div></div>
        <div class="card-body form-stack">
            <div class="field">
                <label class="label">Judul Proyek *</label>
                <input type="text" name="title" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" required placeholder="Contoh: Renovasi Rumah 2 Lantai BSD">
                <?php if ($err = error_msg('title')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Lokasi</label>
                    <input type="text" name="location" class="input" value="<?= e(old('location')) ?>" placeholder="Jakarta Selatan">
                </div>
                <div class="field">
                    <label class="label">Tahun Selesai</label>
                    <input type="number" name="year" class="input <?= has_error('year') ? 'is-invalid' : '' ?>" min="1990" max="2030" value="<?= e(old('year', date('Y'))) ?>">
                </div>
            </div>
            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Spesialisasi</label>
                    <select name="specialization_id" class="select">
                        <option value="">-- Pilih Spesialisasi --</option>
                        <?php foreach ($specializations as $sp): ?>
                            <option value="<?= (int) $sp['id'] ?>" <?= (string) old('specialization_id') === (string) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Nilai Proyek (Rp)</label>
                    <input type="text" inputmode="numeric" data-rupiah name="project_value" class="input <?= has_error('project_value') ? 'is-invalid' : '' ?>" value="<?= e(old('project_value')) ?>" placeholder="Contoh: 150.000.000">
                    <?php if ($err = error_msg('project_value')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="field">
                <label class="label">Foto Proyek (Maks. 5 foto JPG/PNG/WEBP)</label>
                <input type="file" name="photos[]" class="input" accept=".jpg,.jpeg,.png,.webp" multiple>
            </div>
            <div class="field">
                <label class="label">Deskripsi Pekerjaan</label>
                <textarea name="description" class="textarea" rows="3" placeholder="Lingkup pekerjaan, material utama, dan hasil akhir..."><?= e(old('description')) ?></textarea>
            </div>
            <div><button type="submit" class="btn btn-primary">+ Simpan Portofolio</button></div>
        </div>
    </form>

    <form method="POST" action="<?= e(route('kontraktor.services.store')) ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header"><div><h3>Tambah Layanan Katalog Jasa</h3><p class="small muted">Dapat dipesan langsung oleh klien via Direct Booking</p></div></div>
        <div class="card-body form-stack">
            <div class="field">
                <label class="label">Nama Layanan / Paket Jasa *</label>
                <input type="text" name="name" class="input <?= has_error('name') ? 'is-invalid' : '' ?>" value="<?= e(old('name')) ?>" required placeholder="Contoh: Bangun Rumah Standar 2 Lantai">
                <?php if ($err = error_msg('name')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
            </div>
            <div class="field">
                <label class="label">Kategori Spesialisasi (Opsional)</label>
                <select name="specialization_id" class="select">
                    <option value="">-- Pilih Spesialisasi --</option>
                    <?php foreach ($specializations as $sp): ?>
                        <option value="<?= (int) $sp['id'] ?>"><?= e($sp['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Satuan *</label>
                    <?php $oldUnit = old('unit', 'm2'); ?>
                    <select name="unit" class="select" required>
                        <option value="m2" <?= $oldUnit === 'm2' ? 'selected' : '' ?>>Per m² (Meter Persegi)</option>
                        <option value="m3" <?= $oldUnit === 'm3' ? 'selected' : '' ?>>Per m³ (Meter Kubik)</option>
                        <option value="unit" <?= $oldUnit === 'unit' ? 'selected' : '' ?>>Per Unit</option>
                        <option value="titik" <?= $oldUnit === 'titik' ? 'selected' : '' ?>>Per Titik</option>
                        <option value="paket" <?= $oldUnit === 'paket' ? 'selected' : '' ?>>Per Paket (Lump Sum)</option>
                    </select>
                </div>
                <div class="field">
                    <label class="label">Estimasi Durasi (Hari)</label>
                    <input type="number" name="estimated_duration_days" class="input" min="1" max="1095" value="<?= e(old('estimated_duration_days', '60')) ?>">
                </div>
            </div>
            <div class="grid-2" style="gap:.85rem;">
                <div class="field">
                    <label class="label">Harga Minimum (Rp) *</label>
                    <input type="text" inputmode="numeric" data-rupiah name="price_min" class="input <?= has_error('price_min') ? 'is-invalid' : '' ?>" value="<?= e(old('price_min')) ?>" required placeholder="Contoh: 4.500.000">
                    <?php if ($err = error_msg('price_min')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label class="label">Harga Maksimum (Rp) *</label>
                    <input type="text" inputmode="numeric" data-rupiah name="price_max" class="input <?= has_error('price_max') ? 'is-invalid' : '' ?>" value="<?= e(old('price_max')) ?>" required placeholder="Contoh: 6.000.000">
                    <?php if ($err = error_msg('price_max')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="field">
                <label class="label">Rincian Spesifikasi Layanan</label>
                <textarea name="description" class="textarea" rows="3" placeholder="Termasuk material struktur, tenaga kerja, garansi..."><?= e(old('description')) ?></textarea>
            </div>
            <div><button type="submit" class="btn btn-primary">+ Tambah ke Katalog Jasa</button></div>
        </div>
    </form>
</div>

<div class="grid-2" style="gap:1.25rem;align-items:start;">
    <div class="card">
        <div class="card-header"><h3>Daftar Portofolio (<?= count($portfolios) ?>)</h3></div>
        <?php if (empty($portfolios)): ?>
            <div class="card-empty">Belum ada portofolio proyek.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Proyek</th><th class="right">Nilai</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($portfolios as $pf): ?>
                            <tr>
                                <td>
                                    <div style="display:flex;gap:.65rem;align-items:center;">
                                        <?php if (!empty($pf['cover_path'])): ?>
                                            <img src="<?= e(storage_url($pf['cover_path'])) ?>" alt="" style="width:48px;height:36px;object-fit:cover;border-radius:6px;border:1px solid var(--border);flex-shrink:0;">
                                        <?php endif; ?>
                                        <div>
                                            <div class="cell-title"><?= e($pf['title']) ?></div>
                                            <div class="cell-sub"><?= e($pf['location'] ?: '-') ?> &middot; <?= e((string) ($pf['year'] ?: '-')) ?> &middot; <?= (int) $pf['images_count'] ?> foto</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="right num" data-label="Nilai"><?= $pf['project_value'] ? e(rupiah_short($pf['project_value'])) : '-' ?></td>
                                <td class="right" data-label="Aksi">
                                    <form method="POST" action="<?= e(route('kontraktor.portfolio.destroy', $pf['id'])) ?>" onsubmit="return confirm('Hapus portofolio ini?');" style="margin:0;">
                                        <?= csrf_field() ?>
                                        <?= method_field('DELETE') ?>
                                        <button type="submit" class="btn btn-outline-rose btn-sm">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h3>Katalog Jasa Aktif (<?= count($services) ?>)</h3></div>
        <?php if (empty($services)): ?>
            <div class="card-empty">Belum ada layanan jasa yang terdaftar.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Layanan</th><th class="right">Rentang Harga</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($services as $sv): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($sv['name']) ?></div>
                                    <div class="cell-sub"><?= !empty($sv['specialization_name']) ? e($sv['specialization_name']) . ' · ' : '' ?>Per <?= e($sv['unit']) ?> &middot; Est. <?= (int) $sv['estimated_duration_days'] ?> hari</div>
                                </td>
                                <td class="right num small" data-label="Rentang Harga"><strong><?= e(rupiah($sv['price_min'])) ?></strong><div class="cell-sub">s/d <?= e(rupiah($sv['price_max'])) ?></div></td>
                                <td class="right" data-label="Aksi">
                                    <form method="POST" action="<?= e(route('kontraktor.services.destroy', $sv['id'])) ?>" onsubmit="return confirm('Hapus layanan ini?');" style="margin:0;">
                                        <?= csrf_field() ?>
                                        <?= method_field('DELETE') ?>
                                        <button type="submit" class="btn btn-outline-rose btn-sm">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php View::endSection(); ?>
