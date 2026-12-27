<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Komparasi Penawaran Tender');
View::startSection('page-title', 'Komparasi Penawaran & RAB');
View::startSection('page-subtitle', $tender['project_title'] . ' (' . $tender['tender_number'] . ') · Pagu ' . rupiah($tender['budget_ceiling']));
View::startSection('page-actions');
?>
<a href="<?= e(route('klien.projects.index')) ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Proyek</a>
<?php
View::endSection();
View::startSection('content');
?>
<?php if ($contract): ?>
    <div class="alert alert-success">
        <div>Pemenang tender sudah ditetapkan! Kontrak <strong><?= e($contract['contract_number']) ?></strong> telah terbentuk.</div>
        <a href="<?= e(route('projects.room', $tender['project_code'])) ?>" class="btn btn-primary btn-sm alert-cta">Buka Ruang Proyek</a>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div>
            <h3>Daftar Penawaran Kontraktor (<?= !empty($isSealed) ? (int) ($sealedBidsCount ?? 0) : count($bids) ?>)</h3>
            <p class="small muted"><?= !empty($isSealed) ? 'Amplop penawaran tertutup (sealed bid) dibuka otomatis setelah batas waktu berakhir' : 'Diurutkan dari harga penawaran terendah ke tertinggi' ?></p>
        </div>
    </div>
    <?php if (!empty($isSealed)): ?>
        <div class="card-body">
            <div class="alert alert-info" style="margin:0;">
                <?= icon_svg('shield', 18, 18) ?>
                <div>
                    <strong>Amplop Penawaran Masih Tersegel (Sealed Bid)</strong><br>
                    Terdapat <strong><?= (int) ($sealedBidsCount ?? 0) ?></strong> penawaran masuk. Demi menjaga integritas lelang tertutup, rincian harga penawaran, dokumen RAB, dan tombol penetapan pemenang baru dibuka setelah batas waktu <strong><?= e(tgl((string) $tender['bid_deadline'], true)) ?></strong>.
                </div>
            </div>
        </div>
    <?php elseif (empty($bids)): ?>
        <div class="card-empty">Belum ada penawaran masuk dari kontraktor.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Kontraktor &amp; Reputasi</th>
                        <th class="right">Harga Penawaran</th>
                        <th>Durasi &amp; Garansi</th>
                        <th>Proposal &amp; RAB</th>
                        <th class="right">Aksi Awarding</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bids as $b): ?>
                        <?php
                        $diff = (float) $b['offered_price'] - (float) $tender['budget_ceiling'];
                        $bidderEligible = ($b['verification_status'] ?? '') === 'verified'
                            && !empty($b['contractor_is_active'])
                            && empty($b['contractor_banned_at']);
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(route('public.contractors.show', $b['contractor_slug'])) ?>" class="cell-title" style="color:inherit;text-decoration:none;"><?= e($b['company_name']) ?></a>
                                <div class="cell-sub"><?= e($b['business_entity']) ?> &middot; &#9733; <?= number_format((float) $b['rating_avg'], 1) ?> &middot; <?= (int) $b['completed_projects_count'] ?> proyek selesai</div>
                                <div class="cell-sub mono"><?= e($b['bid_number']) ?> &middot; <?= status_badge((string) $b['status'], 'bid') ?></div>
                                <?php if (!$bidderEligible): ?>
                                    <div style="margin-top:.35rem;"><span class="badge badge-rose">Akun Kontraktor Ditangguhkan / Tidak Aktif</span></div>
                                <?php endif; ?>
                            </td>
                            <td class="right num" data-label="Harga Penawaran">
                                <strong style="font-size:15px;"><?= e(rupiah($b['offered_price'])) ?></strong>
                                <div class="cell-sub" style="color:<?= $diff <= 0 ? 'var(--emerald)' : 'var(--rose)' ?>;">
                                    <?= $diff <= 0 ? 'Hemat ' . e(rupiah(abs($diff))) : 'Di atas pagu +' . e(rupiah($diff)) ?>
                                </div>
                            </td>
                            <td class="small" data-label="Durasi &amp; Garansi">
                                <strong><?= (int) $b['duration_days'] ?> hari</strong>
                                <div class="cell-sub">Garansi <?= (int) $b['warranty_days'] ?> hari</div>
                            </td>
                            <td class="small" style="max-width:280px;" data-label="Proposal &amp; RAB">
                                <?= e(str_limit((string) ($b['technical_proposal'] ?? ''), 140)) ?>
                                <?php if (!empty($b['rab_doc'])): ?>
                                    <div style="margin-top:.35rem;">
                                        <a href="<?= e(route('klien.bids.download-rab', $b['rab_doc']['id'])) ?>" class="btn btn-outline btn-sm">Unduh RAB</a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="right" data-label="Aksi Awarding">
                                <?php if (!$contract && in_array($b['status'], ['submitted', 'shortlisted'], true)): ?>
                                    <?php if ($bidderEligible): ?>
                                        <form method="POST" action="<?= e(route('klien.tenders.award', [$tender['id'], $b['id']])) ?>" data-confirm="<?= e('Tetapkan ' . $b['company_name'] . ' sebagai pemenang tender dan terbitkan Kontrak SPK + Invoice Termin 1?') ?>" onsubmit="return confirm(this.dataset.confirm)" style="display:inline-flex;flex-direction:column;gap:.4rem;min-width:190px;">
                                            <?= csrf_field() ?>
                                            <select name="payment_scheme_id" class="select select-sm">
                                                <?php foreach ($schemes as $sc): ?>
                                                    <option value="<?= (int) $sc['id'] ?>"><?= e($sc['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-primary btn-sm btn-block">Tetapkan Pemenang</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="small muted">Tidak dapat dipilih</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?= status_badge((string) $b['status'], 'bid') ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>
