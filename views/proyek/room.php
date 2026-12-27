<?php
use Core\Auth;
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Ruang Proyek — ' . $project['title']);
View::startSection('page-title', $project['title']);
View::startSection('page-subtitle', $project['code'] . ($contract ? ' · Kontrak ' . $contract['contract_number'] . ' · ' . $contract['company_name'] : ' · Belum Terkontrak'));
View::startSection('page-actions');
?>
<div style="display:flex;gap:.5rem;flex-wrap:wrap;">
    <?php if ($contract): ?>
        <a href="<?= e(route('projects.print', [$project['code'], 'spk'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Cetak SPK (A4)</a>
    <?php endif; ?>
    <a href="<?= e(route($isAdmin ? 'admin.dashboard' : ($isContractor ? 'kontraktor.projects.index' : 'klien.projects.index'))) ?>" class="btn btn-ghost btn-sm">&larr; Kembali</a>
</div>
<?php
View::endSection();
View::startSection('content');
$meId = (int) Auth::id();
$snapJsUrl = config('midtrans.is_production')
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js';
$tabs = [
    'milestone'  => '1. Milestone & SPK',
    'progres'    => '2. Log Progres (' . count($progressReports) . ')',
    'pembayaran' => '3. Pembayaran & Escrow (' . count($invoices) . ')',
    'addendum'   => '4. Addendum (' . count($addenda) . ')',
    'vault'      => '5. Project Vault (' . count($documents) . ')',
    'komunikasi' => '6. Chat, BAST & Sengketa',
];
?>
<?php if ($contract): ?>
    <section class="stats">
        <?= stat_card('Nilai Kontrak Aktif', rupiah_short($contract['current_value']), 'Awal: ' . rupiah_short($contract['original_value']), 'navy', 'briefcase') ?>
        <?= stat_card('Saldo Escrow Kontrak', rupiah_short($escrowBalance), 'Dilindungi Milestone Gate', 'emerald', 'wallet') ?>
        <?= stat_card('Progres Fisik', number_format((float) $contract['overall_progress'], 0) . '%', 'Status: ' . strtoupper((string) $contract['status']), 'violet', 'chart') ?>
        <?= stat_card('Durasi & Retensi', (int) $contract['current_duration_days'] . ' Hari', 'Fee ' . $contract['platform_fee_percent'] . '% · Retensi ' . $contract['retention_percent'] . '%', 'amber', 'shield') ?>
    </section>
<?php endif; ?>

<nav class="tabs" aria-label="Navigasi ruang proyek">
    <?php foreach ($tabs as $k => $lbl): ?>
        <a href="<?= e(route('projects.room', [$project['code'], 'tab' => $k])) ?>" class="tab<?= $tab === $k ? ' active' : '' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'milestone'): ?>
    <?php if (!$contract): ?>
        <div class="card"><div class="card-empty">Kontrak SPK belum terbentuk untuk proyek ini.</div></div>
    <?php else: ?>
        <div class="card" style="margin-bottom:1.25rem;">
            <div class="card-header">
                <div><h3>Status Tanda Tangan Digital SPK</h3><p class="small muted">Nomor Kontrak: <span class="mono"><?= e($contract['contract_number']) ?></span></p></div>
                <?= status_badge((string) $contract['status'], 'contract') ?>
            </div>
            <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
                <div style="display:flex;gap:1.5rem;flex-wrap:wrap;" class="small">
                    <div>
                        <div class="muted">Pemilik Proyek (Klien)</div>
                        <strong><?= e($project['client_name']) ?></strong>
                        <div><?= !empty($contract['client_signed_at']) ? '<span style="color:var(--emerald);">Ditandatangani ' . e(tgl($contract['client_signed_at'], true)) . '</span>' : '<span style="color:var(--amber);">Belum ditandatangani</span>' ?></div>
                    </div>
                    <div>
                        <div class="muted">Kontraktor Pelaksana</div>
                        <strong><?= e($contract['company_name']) ?></strong>
                        <div><?= !empty($contract['contractor_signed_at']) ? '<span style="color:var(--emerald);">Ditandatangani ' . e(tgl($contract['contractor_signed_at'], true)) . '</span>' : '<span style="color:var(--amber);">Belum ditandatangani</span>' ?></div>
                    </div>
                </div>
                <div class="inline-actions">
                    <?php if (!in_array((string) $contract['status'], ['terminated', 'cancelled'], true) && (($isClient && empty($contract['client_signed_at'])) || ($isContractor && empty($contract['contractor_signed_at'])))): ?>
                        <form method="POST" action="<?= e(route('projects.sign', $project['code'])) ?>" style="margin:0;">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-primary btn-sm">Tandatangani SPK Digital</button>
                        </form>
                    <?php endif; ?>
                    <a href="<?= e(route('projects.print', [$project['code'], 'spk'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Cetak Dokumen SPK</a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div><h3>Jadwal Termin &amp; Milestone Gate</h3><p class="small muted">Termin berikutnya terbuka otomatis setelah termin sebelumnya dicairkan Admin</p></div></div>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Termin</th><th>Target Progres</th><th class="right">Persentase</th><th class="right">Nominal</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($milestones as $m): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($m['name']) ?></div><div class="cell-sub">Tahap #<?= (int) $m['sequence'] ?> &middot; <?= e(strtoupper(str_replace('_', ' ', (string) $m['type']))) ?></div></td>
                                <td class="small" data-label="Target"><?= number_format((float) $m['progress_target_percent'], 0) ?>%</td>
                                <td class="right num" data-label="Persentase"><?= number_format((float) $m['percentage'], 1) ?>%</td>
                                <td class="right num" data-label="Nominal"><strong><?= e(rupiah($m['amount'])) ?></strong></td>
                                <td data-label="Status"><?= status_badge((string) $m['status'], 'milestone') ?></td>
                                <td class="right" data-label="Aksi">
                                    <?php if ($isClient && in_array((string) $m['status'], ['funded', 'under_review'], true)): ?>
                                        <form method="POST" action="<?= e(route('projects.milestones.approve', [$project['code'], $m['id']])) ?>" onsubmit="return confirm('Setujui termin ini agar Admin mencairkan dana ke kontraktor?');" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm">Setujui Pencairan</button>
                                        </form>
                                    <?php elseif ($m['status'] === 'awaiting_payment' && $isClient): ?>
                                        <a href="<?= e(route('projects.room', [$project['code'], 'tab' => 'pembayaran'])) ?>" class="btn btn-outline btn-sm">Bayar Invoice</a>
                                    <?php else: ?>
                                        <span class="small muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php elseif ($tab === 'progres'): ?>
    <?php if ($isContractor && $contract && in_array((string) $contract['status'], ['active', 'handover', 'retention'], true)): ?>
        <form method="POST" action="<?= e(route('projects.progress.store', $project['code'])) ?>" enctype="multipart/form-data" class="card" style="margin-bottom:1.25rem;">
            <?= csrf_field() ?>
            <div class="card-header"><div><h3>Unggah Laporan Progres Lapangan</h3><p class="small muted">Progres kumulatif terakhir: <?= number_format((float) $contract['overall_progress'], 0) ?>%</p></div></div>
            <div class="card-body form-stack">
                <div class="grid-3" style="gap:.85rem;">
                    <div class="field"><label class="label">Judul Laporan *</label><input type="text" name="title" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" required placeholder="Contoh: Pengecoran Dak Lantai 2"><?php if ($err = error_msg('title')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                    <div class="field"><label class="label">Tanggal Laporan *</label><input type="date" name="report_date" class="input <?= has_error('report_date') ? 'is-invalid' : '' ?>" required value="<?= e(old('report_date', date('Y-m-d'))) ?>"><?php if ($err = error_msg('report_date')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                    <div class="field"><label class="label">Progres Kumulatif (%) *</label><input type="number" step="0.5" min="<?= e((string) $contract['overall_progress']) ?>" max="100" name="cumulative_progress_pct" class="input <?= has_error('cumulative_progress_pct') ? 'is-invalid' : '' ?>" required value="<?= e(old('cumulative_progress_pct', (string) min(100, (float) $contract['overall_progress'] + 10))) ?>"><?php if ($err = error_msg('cumulative_progress_pct')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                </div>
                <div class="grid-3" style="gap:.85rem;">
                    <div class="field">
                        <label class="label">Terkait Termin</label>
                        <select name="milestone_id" class="select">
                            <option value="">-- Umum / Tidak terkait --</option>
                            <?php foreach ($milestones as $m): ?>
                                <option value="<?= (int) $m['id'] ?>" <?= (string) old('milestone_id') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?> (<?= e($m['status']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label class="label">Jumlah Pekerja</label><input type="number" name="workers_count" class="input" min="0" value="<?= e(old('workers_count')) ?>" placeholder="8"></div>
                    <div class="field">
                        <label class="label">Cuaca Lapangan</label>
                        <?php $oldW = old('weather', 'sunny'); ?>
                        <select name="weather" class="select">
                            <option value="sunny" <?= $oldW === 'sunny' ? 'selected' : '' ?>>Cerah</option>
                            <option value="cloudy" <?= $oldW === 'cloudy' ? 'selected' : '' ?>>Berawan</option>
                            <option value="rainy" <?= $oldW === 'rainy' ? 'selected' : '' ?>>Hujan</option>
                            <option value="storm" <?= $oldW === 'storm' ? 'selected' : '' ?>>Badai</option>
                        </select>
                    </div>
                </div>
                <div class="field"><label class="label">Uraian Pekerjaan *</label><textarea name="description" class="textarea <?= has_error('description') ? 'is-invalid' : '' ?>" rows="3" required minlength="10" placeholder="Jelaskan item pekerjaan yang telah diselesaikan..."><?= e(old('description')) ?></textarea><?php if ($err = error_msg('description')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                <div class="grid-2" style="gap:.85rem;">
                    <div class="field"><label class="label">Kendala Lapangan (Opsional)</label><input type="text" name="issues" class="input" value="<?= e(old('issues')) ?>" placeholder="Opsional"></div>
                    <div class="field"><label class="label">Foto Bukti Lapangan (Maks. 5 foto)</label><input type="file" name="photos[]" class="input" accept=".jpg,.jpeg,.png,.webp" multiple></div>
                </div>
                <label class="small" style="display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;">
                    <input type="checkbox" name="is_milestone_claim" value="1"> Ajukan sekaligus sebagai klaim penyelesaian termin terpilih
                </label>
                <div><button type="submit" class="btn btn-primary btn-sm">Kirim Laporan Progres</button></div>
            </div>
        </form>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h3>Riwayat Laporan Progres Lapangan (<?= count($progressReports) ?>)</h3></div>
        <?php if (empty($progressReports)): ?>
            <div class="card-empty">Belum ada laporan progres lapangan yang dikirimkan.</div>
        <?php else: ?>
            <div class="card-body" style="display:flex;flex-direction:column;gap:1rem;">
                <?php foreach ($progressReports as $pr): ?>
                    <div style="border:1px solid var(--border);border-radius:10px;padding:1rem;background:var(--surface-2);">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;margin-bottom:.5rem;">
                            <div>
                                <strong><?= e($pr['title']) ?></strong> &middot; <span class="badge badge-sky"><?= number_format((float) $pr['progress_percent'], 1) ?>%</span>
                                <div class="small muted"><?= e(tgl($pr['report_date'])) ?> &middot; Pelapor: <?= e($pr['reporter_name']) ?><?= $pr['milestone_name'] ? ' · ' . e($pr['milestone_name']) : '' ?></div>
                            </div>
                            <?= status_badge((string) $pr['status'], 'progress') ?>
                        </div>
                        <p class="small" style="margin:.4rem 0;"><?= nl2br(e($pr['description'])) ?></p>
                        <?php if (!empty($pr['photos'])): ?>
                            <div style="display:flex;gap:.45rem;flex-wrap:wrap;margin:.5rem 0;">
                                <?php foreach ($pr['photos'] as $ph): ?>
                                    <a href="<?= e(route('projects.vault.download', [$project['code'], $ph['id']])) ?>" class="btn btn-outline btn-sm"><?= e($ph['original_name'] ?: 'Foto Bukti') ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($pr['review_notes'])): ?>
                            <div class="small" style="margin-top:.4rem;color:var(--amber);"><strong>Catatan Klien:</strong> <?= e($pr['review_notes']) ?></div>
                        <?php endif; ?>
                        <?php if ($isClient && $pr['status'] === 'submitted'): ?>
                            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.75rem;padding-top:.75rem;border-top:1px solid var(--border);">
                                <form method="POST" action="<?= e(route('projects.progress.review', [$project['code'], $pr['id']])) ?>" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="decision" value="approved">
                                    <button type="submit" class="btn btn-primary btn-sm">Setujui Progres</button>
                                </form>
                                <form method="POST" action="<?= e(route('projects.progress.review', [$project['code'], $pr['id']])) ?>" style="display:flex;gap:.4rem;flex:1;min-width:240px;margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="decision" value="revision_requested">
                                    <input type="text" name="review_notes" class="input input-sm" placeholder="Catatan revisi bila ada kekurangan..." required>
                                    <button type="submit" class="btn btn-outline-rose btn-sm">Minta Revisi</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'pembayaran'): ?>
    <?php if ($contract && (string) $contract['status'] === 'pending_signature'): ?>
        <div class="alert alert-warning" style="margin-bottom:1rem;">
            <?= icon_svg('alert', 18, 18) ?>
            <div>
                <strong>Pembayaran Menunggu Tanda Tangan SPK Kedua Pihak.</strong>
                Demi melindungi dana Anda di Escrow, pembayaran invoice baru dibuka setelah Klien dan Kontraktor menandatangani SPK digital di tab <a href="<?= e(route('projects.room', [$project['code'], 'tab' => 'milestone'])) ?>" style="text-decoration:underline;font-weight:700;">1. Milestone &amp; SPK</a>.
            </div>
        </div>
    <?php endif; ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-header"><div><h3>Daftar Tagihan &amp; Invoice Kontrak</h3><p class="small muted">Pembayaran diproses aman ke rekening Escrow via Midtrans</p></div></div>
        <?php if (empty($invoices)): ?>
            <div class="card-empty">Belum ada invoice diterbitkan pada proyek ini.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--mobile-cards">
                    <thead><tr><th>Invoice &amp; Keterangan</th><th>Jatuh Tempo</th><th class="right">Nominal</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($invoices as $inv): ?>
                            <?php $isUnpaid = in_array((string) $inv['status'], ['unpaid', 'overdue'], true); ?>
                            <tr>
                                <td>
                                    <div class="mono" style="font-weight:700;"><?= e($inv['invoice_number']) ?></div>
                                    <div class="cell-sub"><?= e($inv['milestone_name'] ?: ($inv['addendum_title'] ? 'Addendum: ' . $inv['addendum_title'] : 'Tagihan Kontrak')) ?></div>
                                </td>
                                <td class="small" data-label="Jatuh Tempo"><?= $inv['status'] === 'paid' && $inv['paid_at'] ? 'Lunas ' . e(tgl($inv['paid_at'])) : e(tgl($inv['due_date'])) ?></td>
                                <td class="right num" data-label="Nominal"><strong><?= e(rupiah($inv['total_amount'])) ?></strong></td>
                                <td data-label="Status"><?= status_badge((string) $inv['status'], 'invoice') ?></td>
                                <td class="right" data-label="Aksi" style="vertical-align:middle;">
                                    <div style="display:inline-flex;flex-direction:column;gap:.4rem;align-items:stretch;min-width:158px;">
                                        <?php if ($isClient && $isUnpaid): ?>
                                            <?php if ($contract && (string) $contract['status'] === 'pending_signature'): ?>
                                                <a href="<?= e(route('projects.room', [$project['code'], 'tab' => 'milestone'])) ?>" class="btn btn-outline-amber btn-sm btn-block">TTD SPK Dulu</a>
                                            <?php elseif ($hasLiveMidtrans): ?>
                                                <button type="button" class="btn btn-primary btn-sm btn-block" data-snap-url="<?= e(route('projects.invoices.snap', [$project['code'], $inv['id']])) ?>" data-sync-url="<?= e(route('projects.invoices.sync', [$project['code'], $inv['id']])) ?>" onclick="roomPaySnap(this)">Bayar via Midtrans</button>
                                            <?php elseif (config('app.env') === 'local' && !config('midtrans.is_production') && config('midtrans.allow_simulation')): ?>
                                                <form method="POST" action="<?= e(route('projects.invoices.pay', [$project['code'], $inv['id']])) ?>" style="margin:0;width:100%;">
                                                    <?= csrf_field() ?>
                                                    <button type="submit" class="btn btn-primary btn-sm btn-block">Bayar Simulasi Lokal</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="badge badge-amber" title="Konfigurasikan MIDTRANS_CLIENT_KEY &amp; MIDTRANS_SERVER_KEY di .env">Midtrans belum dikonfigurasi</span>
                                            <?php endif; ?>
                                            <?php if (!empty($inv['latest_midtrans'])): ?>
                                                <form method="POST" action="<?= e(route('projects.invoices.sync', [$project['code'], $inv['id']])) ?>" style="margin:0;width:100%;">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="order_id" value="<?= e($inv['latest_midtrans']['order_id']) ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm btn-block">Cek Status Midtrans</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php elseif ($inv['status'] === 'paid'): ?>
                                            <a href="<?= e(route('projects.print', [$project['code'], 'kwitansi', $inv['id']])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm btn-block">Cetak Kwitansi</a>
                                        <?php else: ?>
                                            <span class="small muted">-</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h3>Mutasi Buku Besar Escrow Kontrak</h3></div>
        <?php if (empty($escrowTx)): ?>
            <div class="card-empty">Belum ada transaksi dana Escrow untuk kontrak ini.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kode &amp; Tanggal</th><th>Keterangan</th><th class="right">Nominal</th><th class="right">Saldo Akhir</th></tr></thead>
                    <tbody>
                        <?php foreach ($escrowTx as $tx): ?>
                            <tr>
                                <td class="mono small"><?= e($tx['transaction_code']) ?><div class="cell-sub"><?= e(tgl($tx['created_at'], true)) ?></div></td>
                                <td class="small"><?= e($tx['description'] ?? '-') ?></td>
                                <td class="right num" style="color:<?= $tx['direction'] === 'credit' ? 'var(--emerald)' : 'var(--rose)' ?>;font-weight:700;"><?= $tx['direction'] === 'credit' ? '+' : '-' ?><?= e(rupiah($tx['amount'])) ?></td>
                                <td class="right num"><strong><?= e(rupiah($tx['balance_after'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'addendum'): ?>
    <?php if (($isClient || $isContractor) && $contract && in_array((string) $contract['status'], ['pending_signature', 'active'], true) && !$retention): ?>
        <form method="POST" action="<?= e(route('projects.addenda.store', $project['code'])) ?>" class="card" style="margin-bottom:1.25rem;">
            <?= csrf_field() ?>
            <div class="card-header"><div><h3>Ajukan Addendum Perubahan Kontrak</h3><p class="small muted">Gunakan tanda minus (-) pada perubahan nilai bila mengurangi lingkup pekerjaan (Addendum Negatif)</p></div></div>
            <div class="card-body form-stack">
                <div class="grid-3" style="gap:.85rem;">
                    <div class="field"><label class="label">Judul Perubahan *</label><input type="text" name="title" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" required placeholder="Contoh: Penambahan Kanopi Carport"><?php if ($err = error_msg('title')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                    <div class="field"><label class="label">Perubahan Nilai (Rp) *</label><input type="text" inputmode="numeric" data-rupiah data-allow-negative="1" name="value_change" class="input <?= has_error('value_change') ? 'is-invalid' : '' ?>" value="<?= e(old('value_change')) ?>" required placeholder="Contoh: 15.000.000 atau -5.000.000"><?php if ($err = error_msg('value_change')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                    <div class="field"><label class="label">Perubahan Durasi (Hari) *</label><input type="number" name="duration_change_days" class="input <?= has_error('duration_change_days') ? 'is-invalid' : '' ?>" min="-365" max="365" required value="<?= e(old('duration_change_days', '0')) ?>"><?php if ($err = error_msg('duration_change_days')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                </div>
                <div class="field"><label class="label">Alasan &amp; Rincian Addendum *</label><textarea name="reason" class="textarea <?= has_error('reason') ? 'is-invalid' : '' ?>" rows="2" required minlength="5" placeholder="Jelaskan alasan teknis dan item perubahan..."><?= e(old('reason')) ?></textarea><?php if ($err = error_msg('reason')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                <div><button type="submit" class="btn btn-primary btn-sm">Ajukan Addendum</button></div>
            </div>
        </form>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h3>Daftar Addendum Kontrak (<?= count($addenda) ?>)</h3></div>
        <?php if (empty($addenda)): ?>
            <div class="card-empty">Belum ada pengajuan addendum pada kontrak ini.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Addendum</th><th>Pengaju</th><th class="right">Perubahan Nilai</th><th>Durasi</th><th>Status</th><th class="right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($addenda as $a): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($a['title']) ?></div><div class="cell-sub mono"><?= e($a['addendum_number']) ?></div><div class="cell-sub"><?= e($a['reason']) ?></div></td>
                                <td class="small"><?= e($a['proposer_name']) ?></td>
                                <td class="right num" style="color:<?= (float) $a['value_change'] >= 0 ? 'var(--emerald)' : 'var(--rose)' ?>;font-weight:700;"><?= (float) $a['value_change'] >= 0 ? '+' : '' ?><?= e(rupiah($a['value_change'])) ?><div class="cell-sub">Menjadi <?= e(rupiah($a['value_after'])) ?></div></td>
                                <td class="small"><?= (int) $a['duration_change_days'] >= 0 ? '+' : '' ?><?= (int) $a['duration_change_days'] ?> hari</td>
                                <td><?= status_badge((string) $a['status'], 'addendum') ?></td>
                                <td class="right">
                                    <?php if ($a['status'] === 'pending_approval' && (int) $a['requested_by'] !== $meId && ($isClient || $isContractor)): ?>
                                        <div style="display:inline-flex;gap:.35rem;">
                                            <form method="POST" action="<?= e(route('projects.addenda.respond', [$project['code'], $a['id']])) ?>" style="margin:0;">
                                                <?= csrf_field() ?><input type="hidden" name="decision" value="approved">
                                                <button type="submit" class="btn btn-primary btn-sm">Setujui</button>
                                            </form>
                                            <form method="POST" action="<?= e(route('projects.addenda.respond', [$project['code'], $a['id']])) ?>" style="margin:0;">
                                                <?= csrf_field() ?><input type="hidden" name="decision" value="rejected">
                                                <button type="submit" class="btn btn-outline-rose btn-sm">Tolak</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="small muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($tab === 'vault'): ?>
    <form method="POST" action="<?= e(route('projects.vault.store', $project['code'])) ?>" enctype="multipart/form-data" class="card" style="margin-bottom:1.25rem;">
        <?= csrf_field() ?>
        <div class="card-header"><div><h3>Unggah Dokumen ke Project Vault</h3><p class="small muted">Disimpan pada penyimpanan privat dengan checksum SHA-256 &amp; versioning otomatis</p></div></div>
        <div class="card-body">
            <div class="grid-3" style="gap:.85rem;align-items:end;">
                <div class="field" style="margin:0;"><label class="label">Judul Dokumen *</label><input type="text" name="title" class="input <?= has_error('title') ? 'is-invalid' : '' ?>" value="<?= e(old('title')) ?>" required placeholder="Contoh: Gambar Kerja Revisi 2"></div>
                <div class="field" style="margin:0;">
                    <label class="label">Kategori *</label>
                    <select name="category" class="select" required>
                        <option value="floor_plan">Denah / Gambar Kerja</option>
                        <option value="rab">RAB / BoQ</option>
                        <option value="site_photo">Foto Lokasi</option>
                        <option value="spk">Dokumen SPK</option>
                        <option value="addendum">Lampiran Addendum</option>
                        <option value="bast">Lampiran BAST</option>
                        <option value="dispute_evidence">Bukti Sengketa</option>
                        <option value="other">Lainnya</option>
                    </select>
                </div>
                <div class="field" style="margin:0;"><label class="label">Berkas (Maks. 10 MB) *</label><input type="file" name="file" class="input" required accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.doc,.docx"></div>
            </div>
            <div style="margin-top:.85rem;"><button type="submit" class="btn btn-primary btn-sm">Unggah ke Vault</button></div>
        </div>
    </form>

    <div class="card">
        <div class="card-header"><h3>Arsip Dokumen Proyek (<?= count($documents) ?>)</h3></div>
        <?php if (empty($documents)): ?>
            <div class="card-empty">Belum ada dokumen tersimpan di Project Vault.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Dokumen</th><th>Kategori &amp; Versi</th><th>SHA-256</th><th>Pengunggah</th><th class="right">Unduh</th></tr></thead>
                    <tbody>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($doc['title']) ?></div><div class="cell-sub"><?= e($doc['original_name']) ?> (<?= number_format(((int) $doc['size_bytes']) / 1024, 1) ?> KB)</div></td>
                                <td class="small"><span class="badge badge-slate"><?= e($doc['category']) ?></span> v<?= (int) $doc['version'] ?></td>
                                <td class="mono small muted"><?= e(substr((string) ($doc['checksum_sha256'] ?: '-'), 0, 14)) ?>&hellip;</td>
                                <td class="small"><?= e($doc['uploader_name'] ?: '-') ?><div class="cell-sub"><?= e(tgl($doc['created_at'], true)) ?></div></td>
                                <td class="right"><a href="<?= e(route('projects.vault.download', [$project['code'], $doc['id']])) ?>" class="btn btn-outline btn-sm">Unduh</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php else: /* komunikasi */ ?>
    <div class="grid-2" style="gap:1.25rem;align-items:start;">
        <div class="stack">
            <div class="card">
                <div class="card-header"><h3>Ruang Diskusi Proyek</h3></div>
                <div class="chat-box">
                    <?php if (empty($messages)): ?>
                        <div class="small muted">Belum ada pesan. Mulai diskusi teknis dengan pihak terkait.</div>
                    <?php else: ?>
                        <?php foreach ($messages as $m): ?>
                            <div class="chat-msg<?= (int) $m['sender_id'] === $meId ? ' mine' : '' ?>">
                                <div class="chat-meta">
                                    <strong><?= e($m['sender_name']) ?> (<?= e(strtoupper((string) $m['sender_role'])) ?>)</strong>
                                    <span><?= e(tgl($m['created_at'], true)) ?></span>
                                </div>
                                <div class="small"><?= nl2br(e($m['body'])) ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="card-body" style="padding-top:.75rem;border-top:1px solid var(--border);">
                    <form method="POST" action="<?= e(route('projects.messages.store', $project['code'])) ?>" class="inline-actions" style="flex-wrap:nowrap;">
                        <?= csrf_field() ?>
                        <input type="text" name="body" class="input input-sm" style="flex:1;" required placeholder="Tulis pesan proyek...">
                        <button type="submit" class="btn btn-primary btn-sm">Kirim</button>
                    </form>
                </div>
            </div>

            <?php if ($contract): ?>
                <div class="card">
                    <div class="card-header">
                        <h3>Berita Acara Serah Terima (BAST) &amp; Retensi</h3>
                        <?php if (!empty($handovers)): ?>
                            <a href="<?= e(route('projects.print', [$project['code'], 'bast'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Cetak BAST (A4)</a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body form-stack">
                        <?php
                        $phoRow = null; $fhoRow = null;
                        foreach ($handovers as $h) {
                            if ($h['type'] === 'pho') $phoRow = $h;
                            if ($h['type'] === 'fho') $fhoRow = $h;
                        }
                        ?>
                        <?php foreach ($handovers as $h): ?>
                            <?php
                            $isPendingSign = (string) ($h['status'] ?? '') === 'pending_signature';
                            $iNeedToSign = $isPendingSign && (
                                ($isClient && empty($h['client_signed_at'])) ||
                                ($isContractor && empty($h['contractor_signed_at']))
                            );
                            ?>
                            <div style="padding:.75rem;border:1px solid var(--border);border-radius:8px;background:var(--surface-2);">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
                                    <strong class="mono"><?= e($h['bast_number']) ?> (<?= e(strtoupper((string) $h['type'])) ?>)</strong>
                                    <?= status_badge((string) ($h['status'] ?? 'signed'), 'handover') ?>
                                </div>
                                <div class="small muted" style="margin-top:.25rem;"><?= e(tgl($h['inspection_date'])) ?> &middot; <?= e($h['defect_notes'] ?? '-') ?></div>
                                <div class="small muted" style="margin-top:.25rem;">
                                    TTD Klien: <?= !empty($h['client_signed_at']) ? e(tgl($h['client_signed_at'], true)) : 'Belum' ?> &middot;
                                    TTD Kontraktor: <?= !empty($h['contractor_signed_at']) ? e(tgl($h['contractor_signed_at'], true)) : 'Belum' ?>
                                </div>
                                <?php if ($iNeedToSign): ?>
                                    <form method="POST" action="<?= e(route('projects.handover', $project['code'])) ?>" class="inline-actions" style="margin-top:.6rem;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="type" value="<?= e($h['type']) ?>">
                                        <input type="text" name="inspection_notes" class="input input-sm" style="flex:1;min-width:160px;" placeholder="Catatan konfirmasi (opsional)...">
                                        <button type="submit" class="btn btn-primary btn-sm">Konfirmasi &amp; Tandatangani <?= e(strtoupper((string) $h['type'])) ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($retention): ?>
                            <div class="alert alert-info" style="margin-bottom:0;">
                                <div>Dana Retensi: <strong><?= e(rupiah($retention['amount'])) ?></strong> &middot; Jatuh tempo <?= e(tgl($retention['release_due_at'])) ?> &middot; Status: <?= status_badge((string) $retention['status'], 'retention') ?></div>
                            </div>
                        <?php endif; ?>
                        <?php
                        $canProposePho = !$phoRow && in_array((string) $contract['status'], ['active', 'handover'], true);
                        $canProposeFho = $phoRow && (string) $phoRow['status'] === 'signed' && !$fhoRow && in_array((string) $contract['status'], ['retention', 'handover'], true);
                        ?>
                        <?php if (($isClient || $isContractor) && ($canProposePho || $canProposeFho)): ?>
                            <form method="POST" action="<?= e(route('projects.handover', $project['code'])) ?>" class="form-stack">
                                <?= csrf_field() ?>
                                <input type="hidden" name="type" value="<?= $canProposeFho ? 'fho' : 'pho' ?>">
                                <div class="field" style="margin:0;"><label class="label">Catatan Pemeriksaan <?= $canProposeFho ? 'BAST II (FHO)' : 'BAST I (PHO)' ?></label><input type="text" name="inspection_notes" class="input" placeholder="Pekerjaan telah selesai sesuai spesifikasi kontrak..."></div>
                                <button type="submit" class="btn btn-primary btn-sm" <?= ((float) $contract['overall_progress'] < 100) ? 'disabled' : '' ?>>
                                    Ajukan &amp; Tandatangani <?= $canProposeFho ? 'BAST II (FHO)' : 'BAST I (PHO — Wajib Progres 100%)' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="stack">
            <?php if ($contract): ?>
                <div class="card">
                    <div class="card-header"><h3>Ulasan &amp; Rating Kontraktor</h3></div>
                    <div class="card-body">
                        <?php if ($review): ?>
                            <div style="font-weight:700;font-size:1.1rem;color:var(--amber);">&#9733; <?= e((string) $review['rating']) ?> / 5.0</div>
                            <div class="small muted">Kualitas <?= (int) $review['quality_rating'] ?>/5 · Ketepatan <?= (int) $review['timeliness_rating'] ?>/5 · Komunikasi <?= (int) $review['communication_rating'] ?>/5</div>
                            <p class="small" style="margin:.5rem 0 0;"><?= nl2br(e($review['comment'])) ?></p>
                        <?php elseif ($isClient && in_array((string) $contract['status'], ['retention', 'completed'], true)): ?>
                            <form method="POST" action="<?= e(route('projects.reviews.store', $project['code'])) ?>" class="form-stack">
                                <?= csrf_field() ?>
                                <div class="grid-2" style="gap:.65rem;">
                                    <div class="field" style="margin:0;"><label class="label">Keseluruhan (1-5)</label><input type="number" name="rating_overall" class="input" min="1" max="5" value="5" required></div>
                                    <div class="field" style="margin:0;"><label class="label">Kualitas (1-5)</label><input type="number" name="rating_quality" class="input" min="1" max="5" value="5" required></div>
                                    <div class="field" style="margin:0;"><label class="label">Ketepatan Waktu (1-5)</label><input type="number" name="rating_timeliness" class="input" min="1" max="5" value="5" required></div>
                                    <div class="field" style="margin:0;"><label class="label">Komunikasi (1-5)</label><input type="number" name="rating_communication" class="input" min="1" max="5" value="5" required></div>
                                </div>
                                <div class="field" style="margin:0;"><label class="label">Ulasan Proyek *</label><textarea name="comment" class="textarea" rows="2" required minlength="5" placeholder="Bagikan pengalaman Anda bekerja sama dengan kontraktor ini..."></textarea></div>
                                <button type="submit" class="btn btn-primary btn-sm">Kirim Ulasan</button>
                            </form>
                        <?php else: ?>
                            <div class="small muted">Ulasan dapat diisi Klien setelah proyek memasuki tahap Serah Terima / Selesai.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3>Pusat Sengketa &amp; Mediasi Escrow</h3></div>
                    <div class="card-body form-stack">
                        <?php foreach ($disputes as $dsp): ?>
                            <div style="border:1px solid var(--border);border-radius:10px;padding:.85rem;background:var(--surface-2);">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.35rem;">
                                    <strong class="mono"><?= e($dsp['ticket_number']) ?> — <?= e($dsp['subject']) ?></strong>
                                    <?= status_badge((string) $dsp['status'], 'dispute') ?>
                                </div>
                                <div class="small muted" style="margin-bottom:.5rem;"><?= nl2br(e($dsp['description'])) ?></div>
                                <?php foreach ($dsp['messages'] as $dm): ?>
                                    <div class="small" style="padding:.4rem .6rem;margin-bottom:.35rem;border-radius:6px;background:var(--surface);border:1px solid var(--border);">
                                        <strong><?= e($dm['sender_name']) ?>:</strong> <?= nl2br(e($dm['message'])) ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (!in_array((string) $dsp['status'], ['resolved', 'closed'], true)): ?>
                                    <form method="POST" action="<?= e(route('projects.disputes.reply', [$project['code'], $dsp['id']])) ?>" class="inline-actions" style="margin-top:.5rem;">
                                        <?= csrf_field() ?>
                                        <input type="text" name="body" class="input input-sm" style="flex:1;" required placeholder="Tanggapan sengketa...">
                                        <button type="submit" class="btn btn-outline btn-sm">Balas</button>
                                    </form>
                                <?php elseif (!empty($dsp['resolution_notes'])): ?>
                                    <div class="small" style="margin-top:.4rem;color:var(--emerald);"><strong>Putusan Admin (<?= e($dsp['resolution']) ?>):</strong> <?= e($dsp['resolution_notes']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if (($isClient || $isContractor) && !in_array((string) $contract['status'], ['terminated', 'cancelled', 'completed'], true)): ?>
                            <form method="POST" action="<?= e(route('projects.disputes.store', $project['code'])) ?>" class="form-stack" style="padding-top:.75rem;border-top:1px solid var(--border);">
                                <?= csrf_field() ?>
                                <h4 style="margin:0;">Buka Tiket Sengketa Baru</h4>
                                <div class="grid-2" style="gap:.65rem;">
                                    <div class="field">
                                        <label class="label">Kategori *</label>
                                        <select name="category" class="select" required>
                                            <option value="progress_quality">Kualitas / Progres Pekerjaan</option>
                                            <option value="payment">Pembayaran / Escrow</option>
                                            <option value="delay">Keterlambatan Jadwal</option>
                                            <option value="addendum">Perselisihan Addendum</option>
                                            <option value="retention_claim">Klaim Retensi / Cacat Mutu</option>
                                            <option value="other">Lainnya</option>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <label class="label">Prioritas</label>
                                        <select name="priority" class="select">
                                            <option value="medium">Sedang</option>
                                            <option value="high">Tinggi</option>
                                            <option value="low">Rendah</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="field"><label class="label">Subjek Sengketa *</label><input type="text" name="subject" class="input <?= has_error('subject') ? 'is-invalid' : '' ?>" value="<?= e(old('subject')) ?>" required minlength="5" placeholder="Ringkas pokok permasalahan..."><?php if ($err = error_msg('subject')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                                <div class="field"><label class="label">Kronologi &amp; Tuntutan *</label><textarea name="description" class="textarea <?= has_error('description') ? 'is-invalid' : '' ?>" rows="2" required minlength="10"><?= e(old('description')) ?></textarea><?php if ($err = error_msg('description')): ?><span class="field-error"><?= e($err) ?></span><?php endif; ?></div>
                                <button type="submit" class="btn btn-outline-rose btn-sm">Buka Tiket Sengketa (Tahan Pencairan)</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
<?php View::endSection(); ?>

<?php if ($tab === 'pembayaran' && $hasLiveMidtrans): ?>
    <?php View::startPush('scripts'); ?>
    <script src="<?= e($snapJsUrl) ?>" data-client-key="<?= e((string) config('midtrans.client_key')) ?>"></script>
    <script>
        function roomSyncMidtrans(syncUrl, orderId) {
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            fetch(syncUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ order_id: orderId })
            }).finally(function () { window.location.reload(); });
        }
        async function roomPaySnap(btn) {
            var snapUrl = btn ? btn.getAttribute('data-snap-url') : '';
            var syncUrl = btn ? btn.getAttribute('data-sync-url') : '';
            if (!snapUrl || !syncUrl) return;
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            var orig = btn ? btn.innerText : '';
            if (btn) { btn.disabled = true; btn.innerText = 'Memuat Midtrans...'; }
            try {
                var r = await fetch(snapUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                var j = await r.json();
                if (!r.ok || !j.success || !j.data || !j.data.snap_token) { alert(j.message || 'Gagal membuka Midtrans Snap.'); return; }
                var tok = j.data.snap_token, oid = j.data.order_id;
                if (typeof window.snap !== 'undefined') {
                    window.snap.pay(tok, {
                        onSuccess: function () { roomSyncMidtrans(syncUrl, oid); },
                        onPending: function () { roomSyncMidtrans(syncUrl, oid); },
                        onError: function () { alert('Pembayaran gagal diproses.'); },
                        onClose: function () { roomSyncMidtrans(syncUrl, oid); }
                    });
                } else if (j.data.redirect_url && /^https:\/\//i.test(String(j.data.redirect_url))) {
                    window.open(j.data.redirect_url, '_blank', 'noopener,noreferrer');
                    window.location.reload();
                }
            } catch (e) {
                alert('Kesalahan jaringan saat menghubungi Midtrans.');
            } finally {
                if (btn) { btn.disabled = false; btn.innerText = orig; }
            }
        }
    </script>
    <?php View::endPush(); ?>
<?php endif; ?>
