<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Kasir Escrow & Pencairan');
View::startSection('page-title', 'Manajemen Rekening Escrow & Pencairan Dana');
View::startSection('page-subtitle', 'Cairkan termin disetujui klien, addendum positif lunas, dan pelepasan dana retensi BAST II (ALG-08)');
View::startSection('content');
?>
<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header">
        <div><h3>Antrean Pencairan Termin Disetujui Klien (<?= count($approvedMilestones) ?>)</h3><p class="small muted">Potongan biaya layanan platform dan retensi (pada termin akhir) dihitung otomatis oleh EscrowDisbursementService</p></div>
    </div>
    <?php if (empty($approvedMilestones)): ?>
        <div class="card-empty">Tidak ada termin yang menunggu pencairan saat ini.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek &amp; Termin</th><th>Rekening Kontraktor</th><th class="right">Nilai Bruto</th><th class="right">Aksi Pencairan</th></tr></thead>
                <tbody>
                    <?php foreach ($approvedMilestones as $m): ?>
                        <?php $hasBank = !empty($m['bank_name']) && !empty($m['bank_account_number']) && !empty($m['bank_account_holder']); $hasDispute = (int) $m['open_disputes'] > 0; ?>
                        <tr>
                            <td>
                                <div class="cell-title"><a href="<?= e(route('projects.room', $m['project_code'])) ?>"><?= e($m['project_title']) ?></a></div>
                                <div class="cell-sub"><?= e($m['name']) ?> &middot; <span class="mono"><?= e($m['contract_number']) ?></span></div>
                                <?php if ($hasDispute): ?><div class="cell-sub" style="color:var(--rose);font-weight:700;">DITANGGUHKAN: Ada sengketa aktif!</div><?php endif; ?>
                            </td>
                            <td class="small" data-label="Rekening">
                                <strong><?= e($m['company_name']) ?></strong>
                                <div class="cell-sub mono"><?= $hasBank ? e($m['bank_name'] . ' ' . $m['bank_account_number']) : '<span style="color:var(--rose);">Rekening belum lengkap!</span>' ?></div>
                            </td>
                            <td class="right num" data-label="Nilai Bruto"><strong><?= e(rupiah($m['amount'])) ?></strong><div class="cell-sub">Fee <?= e((string) $m['platform_fee_percent']) ?>%</div></td>
                            <td class="right" data-label="Aksi" style="min-width:250px;">
                                <form method="POST" action="<?= e(route('admin.escrow.disburse', $m['id'])) ?>" class="inline-actions inline-actions--end" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="text" name="transfer_reference" maxlength="100" class="input input-sm" style="max-width:145px;" placeholder="Ref. Transfer (opsional)" <?= (!$hasBank || $hasDispute) ? 'disabled' : '' ?>>
                                    <button type="submit" class="btn btn-primary btn-sm" <?= (!$hasBank || $hasDispute) ? 'disabled' : '' ?>>Cairkan</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($approvedAddenda)): ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-header"><h3>Antrean Pencairan Addendum Positif Lunas (<?= count($approvedAddenda) ?>)</h3></div>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Addendum &amp; Proyek</th><th>Kontraktor</th><th class="right">Nominal</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($approvedAddenda as $a): ?>
                        <?php
                        $addMissingBank = empty($a['bank_name']) || empty($a['bank_account_number']) || empty($a['bank_account_holder']);
                        $addHasDispute = (int) ($a['open_disputes'] ?? 0) > 0;
                        $addBlocked = $addMissingBank || $addHasDispute;
                        ?>
                        <tr>
                            <td><div class="cell-title"><?= e($a['title']) ?></div><div class="cell-sub mono"><?= e($a['addendum_number']) ?> &middot; <?= e($a['project_title']) ?></div></td>
                            <td class="small" data-label="Kontraktor">
                                <?= e($a['company_name']) ?>
                                <div class="cell-sub mono"><?= e(($a['bank_name'] ?: '-') . ' ' . ($a['bank_account_number'] ?: 'Belum diisi')) ?></div>
                                <?php if ($addHasDispute): ?><span class="badge badge-rose">Sengketa Aktif (BR-09)</span><?php endif; ?>
                                <?php if ($addMissingBank): ?><span class="badge badge-amber">Rekening belum lengkap</span><?php endif; ?>
                            </td>
                            <td class="right num" data-label="Nominal"><strong><?= e(rupiah($a['paid_amount'])) ?></strong></td>
                            <td class="right" data-label="Aksi">
                                <form method="POST" action="<?= e(route('admin.escrow.disburse-addendum', $a['id'])) ?>" class="inline-actions inline-actions--end" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="text" name="transfer_reference" class="input input-sm" style="max-width:145px;" placeholder="Ref. Transfer" maxlength="100" <?= $addBlocked ? 'disabled' : '' ?>>
                                    <button type="submit" class="btn btn-primary btn-sm" <?= $addBlocked ? 'disabled' : '' ?>>Cairkan</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom:1.25rem;">
    <div class="card-header"><h3>Dana Retensi Ditahan (<?= count($heldRetentions) ?>)</h3></div>
    <?php if (empty($heldRetentions)): ?>
        <div class="card-empty">Tidak ada dana retensi yang sedang ditahan.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek &amp; Kontrak</th><th>Kontraktor</th><th>Jatuh Tempo</th><th class="right">Nominal</th><th class="right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($heldRetentions as $r): ?>
                        <?php
                        $retMissingBank = empty($r['bank_name']) || empty($r['bank_account_number']) || empty($r['bank_account_holder']);
                        $retHasDispute = (int) ($r['open_disputes'] ?? 0) > 0;
                        $retHasFho = (int) ($r['has_signed_fho'] ?? 0) > 0;
                        $retMatured = !empty($r['release_due_at']) && strtotime((string) $r['release_due_at']) <= time();
                        $retNotReady = !$retHasFho && !$retMatured;
                        $retBlocked = $retMissingBank || $retHasDispute || $retNotReady;
                        ?>
                        <tr>
                            <td><div class="cell-title"><a href="<?= e(route('projects.room', $r['project_code'])) ?>"><?= e($r['project_title']) ?></a></div><div class="cell-sub mono"><?= e($r['contract_number']) ?></div></td>
                            <td class="small" data-label="Kontraktor">
                                <?= e($r['company_name']) ?>
                                <div class="cell-sub mono"><?= e(($r['bank_name'] ?: '-') . ' ' . ($r['bank_account_number'] ?: 'Belum diisi')) ?></div>
                                <?php if ($retHasDispute): ?><span class="badge badge-rose">Sengketa Aktif (BR-09)</span><?php endif; ?>
                                <?php if ($retMissingBank): ?><span class="badge badge-amber">Rekening belum lengkap</span><?php endif; ?>
                                <?php if ($retNotReady): ?><span class="badge badge-slate">Menunggu FHO / Jatuh Tempo</span><?php endif; ?>
                            </td>
                            <td class="small" data-label="Jatuh Tempo"><?= e(tgl($r['release_due_at'])) ?></td>
                            <td class="right num" data-label="Nominal"><strong><?= e(rupiah($r['amount'])) ?></strong></td>
                            <td class="right" data-label="Aksi">
                                <form method="POST" action="<?= e(route('admin.escrow.release-retention', $r['id'])) ?>" class="inline-actions inline-actions--end" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="text" name="transfer_reference" class="input input-sm" style="max-width:145px;" placeholder="Ref. Transfer" maxlength="100" <?= $retBlocked ? 'disabled' : '' ?>>
                                    <button type="submit" class="btn btn-primary btn-sm" <?= $retBlocked ? 'disabled' : '' ?>>Lepas Retensi</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="grid-2" style="gap:1.25rem;align-items:start;">
    <div class="card">
        <div class="card-header"><h3>Riwayat Pencairan Terakhir</h3></div>
        <?php if (empty($disbursements)): ?>
            <div class="card-empty">Belum ada pencairan tercatat.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Nomor &amp; Kontraktor</th><th class="right">Netto</th></tr></thead>
                    <tbody>
                        <?php foreach ($disbursements as $d): ?>
                            <tr>
                                <td class="small"><strong class="mono"><?= e($d['disbursement_number']) ?></strong><div class="cell-sub"><?= e($d['company_name']) ?> &middot; <?= e(tgl($d['processed_at'], true)) ?></div></td>
                                <td class="right num" style="color:var(--emerald);"><strong><?= e(rupiah($d['net_amount'])) ?></strong><div class="cell-sub">Fee <?= e(rupiah($d['platform_fee'])) ?></div></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h3>Mutasi Buku Besar Escrow</h3></div>
        <?php if (empty($ledger)): ?>
            <div class="card-empty">Belum ada mutasi buku besar Escrow.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Transaksi</th><th class="right">Nominal &amp; Saldo</th></tr></thead>
                    <tbody>
                        <?php foreach ($ledger as $tx): ?>
                            <tr>
                                <td class="small"><strong class="mono"><?= e($tx['transaction_code']) ?></strong><div class="cell-sub"><?= e($tx['description'] ?? '-') ?></div></td>
                                <td class="right num">
                                    <span style="color:<?= $tx['direction'] === 'credit' ? 'var(--emerald)' : 'var(--rose)' ?>;font-weight:700;"><?= $tx['direction'] === 'credit' ? '+' : '-' ?><?= e(rupiah($tx['amount'])) ?></span>
                                    <div class="cell-sub">Saldo <?= e(rupiah($tx['balance_after'])) ?></div>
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
