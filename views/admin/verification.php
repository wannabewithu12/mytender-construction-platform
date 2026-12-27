<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Verifikasi Kontraktor (KYC)');
View::startSection('page-title', 'Verifikasi Legalitas Kontraktor (KYC)');
View::startSection('page-subtitle', 'Tinjau dokumen NIB, SIUJK, SBU, NPWP, dan data rekening bank sebelum memberikan lencana Terverifikasi');
View::startSection('page-actions');
?>
<a href="<?= e(route('admin.disputes.index')) ?>" class="btn btn-outline btn-sm">Mediasi Sengketa &rarr;</a>
<?php
View::endSection();
View::startSection('content');
$tabs = [
    'pending'    => 'Menunggu Review',
    'verified'   => 'Terverifikasi',
    'rejected'   => 'Ditolak',
    'unverified' => 'Belum Unggah',
    'suspended'  => 'Ditangguhkan',
    'all'        => 'Semua',
];
?>
<nav class="tabs" aria-label="Filter status verifikasi">
    <?php foreach ($tabs as $k => $lbl): ?>
        <a href="<?= e(route('admin.verification.index', ['status' => $k])) ?>" class="tab<?= $status === $k ? ' active' : '' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
</nav>

<?php if (empty($contractors)): ?>
    <div class="card"><div class="card-empty">Tidak ada kontraktor pada kategori status ini.</div></div>
<?php else: ?>
    <div class="stack">
        <?php foreach ($contractors as $c): ?>
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 style="margin:0;"><?= e($c['company_name']) ?> <span class="small muted">(<?= e($c['business_entity']) ?>)</span></h3>
                        <p class="small muted" style="margin:.15rem 0 0;">PIC: <?= e($c['owner_name']) ?> &middot; <?= e($c['email']) ?> &middot; <?= e($c['phone'] ?: '-') ?> &middot; <?= e($c['regency_name'] ?: 'Lokasi belum diisi') ?></p>
                    </div>
                    <?= status_badge((string) $c['verification_status'], 'verification') ?>
                </div>
                <div class="card-body grid-2" style="gap:1.25rem;align-items:start;">
                    <div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-bottom:.85rem;" class="small">
                            <div><span class="muted">NIB:</span> <strong class="mono"><?= e($c['nib'] ?: '-') ?></strong></div>
                            <div><span class="muted">NPWP:</span> <strong class="mono"><?= e($c['npwp'] ?: '-') ?></strong></div>
                            <div><span class="muted">SBU:</span> <strong><?= e(strtoupper((string) ($c['business_qualification'] ?: '-'))) ?></strong></div>
                            <div><span class="muted">Berdiri:</span> <strong><?= e((string) ($c['established_year'] ?: '-')) ?></strong></div>
                            <div style="grid-column:span 2;"><span class="muted">Rekening Bank:</span> <strong><?= e($c['bank_name'] ?: '-') ?> <?= e($c['bank_account_number'] ?: 'Belum diisi') ?></strong> <?= $c['bank_account_holder'] ? '(a.n. ' . e($c['bank_account_holder']) . ')' : '' ?></div>
                        </div>

                        <h4 style="margin:0 0 .5rem;font-size:.88rem;">Dokumen Legalitas (<?= count($c['documents']) ?>)</h4>
                        <?php if (empty($c['documents'])): ?>
                            <p class="small muted">Belum ada berkas legalitas yang diunggah.</p>
                        <?php else: ?>
                            <div style="display:flex;flex-direction:column;gap:.45rem;">
                                <?php foreach ($c['documents'] as $doc): ?>
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.5rem .75rem;border:1px solid var(--border);border-radius:8px;background:var(--surface-2);">
                                        <div class="small">
                                            <strong><?= e(strtoupper((string) $doc['type'])) ?></strong>
                                            <span class="muted mono">&middot; <?= e($doc['document_number'] ?: $doc['original_name']) ?></span>
                                        </div>
                                        <div style="display:flex;gap:.4rem;align-items:center;">
                                            <?= status_badge((string) $doc['status'], 'verification') ?>
                                            <a href="<?= e(route('legal-documents.download', $doc['id'])) ?>" class="btn btn-outline btn-sm" target="_blank" rel="noopener noreferrer">Unduh Dokumen</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="<?= e(route('admin.verification.decide', $c['id'])) ?>" style="padding:1rem;border:1px solid var(--border);border-radius:10px;background:var(--surface-2);" class="form-stack">
                        <?= csrf_field() ?>
                        <h4 style="margin:0;">Keputusan Verifikasi Admin</h4>
                        <div class="field" style="margin:0;">
                            <label class="label">Tetapkan Status *</label>
                            <select name="decision" class="select" required>
                                <option value="verified" <?= $c['verification_status'] === 'verified' ? 'selected' : '' ?>>Setujui (Terverifikasi)</option>
                                <option value="rejected" <?= $c['verification_status'] === 'rejected' ? 'selected' : '' ?>>Tolak Verifikasi</option>
                                <option value="suspended" <?= $c['verification_status'] === 'suspended' ? 'selected' : '' ?>>Tangguhkan (Suspended)</option>
                            </select>
                        </div>
                        <div class="field" style="margin:0;">
                            <label class="label">Catatan / Alasan Penolakan (Wajib jika Menolak)</label>
                            <textarea name="rejection_reason" class="textarea" rows="2" placeholder="Contoh: NIB buram / NPWP tidak sesuai badan usaha..."><?= e($c['rejection_reason'] ?? '') ?></textarea>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Keputusan</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php View::endSection(); ?>
