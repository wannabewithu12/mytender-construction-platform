<?php
use Core\View;

View::extend('layouts.app');
View::startSection('title', 'Pembayaran & Escrow');
View::startSection('page-title', 'Pembayaran & Escrow');
View::startSection('page-subtitle', 'Tetapkan pemenang penawaran, bayar tagihan termin via Midtrans, cetak kwitansi, dan pantau mutasi Escrow');
View::startSection('content');
$snapJsUrl = config('midtrans.is_production')
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js';
?>
<section class="stats" style="margin-bottom:1.25rem;">
    <?= stat_card('Saldo Escrow Aktif', rupiah_short($stats['escrow_balance']), count($contracts) . ' kontrak tercatat', 'emerald', 'wallet') ?>
    <?= stat_card('Total Terbayar', rupiah_short($stats['total_paid']), $stats['paid_count'] . ' invoice lunas', 'navy', 'check') ?>
    <?= stat_card('Menunggu Pembayaran', rupiah_short($stats['total_unpaid']), $stats['unpaid_count'] . ' tagihan aktif', 'amber', 'credit-card') ?>
    <?= stat_card('Siap Lanjut SPK', (string) $stats['ready_action_count'], 'Penawaran menunggu dipilih', 'violet', 'gavel') ?>
</section>

<?php if (!empty($readyToAwardTenders) || !empty($readyToAcceptBookings)): ?>
    <div class="card" style="margin-bottom:1.25rem;">
        <div class="card-header">
            <div><h3>Penawaran Kontraktor Siap Dipilih &amp; Dibayar</h3><p class="small muted">Tetapkan pemenang untuk menerbitkan Kontrak SPK &amp; Invoice Termin 1 agar langsung bisa dibayar ke Escrow</p></div>
            <span class="badge badge-amber"><?= (int) $stats['ready_action_count'] ?> Siap Diproses</span>
        </div>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Proyek &amp; Metode</th><th>Penawaran Kontraktor</th><th class="right">Nilai Penawaran</th><th class="right">Aksi Lanjut Bayar</th></tr></thead>
                <tbody>
                    <?php foreach ($readyToAwardTenders as $rt): ?>
                        <?php $topBid = $rt['bids'][0] ?? null; if (!$topBid) continue; ?>
                        <tr>
                            <td><div class="cell-title"><?= e($rt['project_title']) ?></div><div class="cell-sub mono"><?= e($rt['tender_number']) ?> · Open Tender · <?= e($rt['regency_name'] ?? '-') ?></div></td>
                            <td data-label="Kontraktor"><div class="cell-title"><?= e($topBid['company_name']) ?></div><div class="cell-sub mono"><?= e($topBid['bid_number']) ?> · <?= (int) $topBid['duration_days'] ?> hari</div></td>
                            <td class="right num" data-label="Nilai"><strong><?= e(rupiah($topBid['offered_price'])) ?></strong><div class="cell-sub">Pagu <?= e(rupiah($rt['budget_ceiling'])) ?></div></td>
                            <td class="right" data-label="Aksi">
                                <form method="POST" action="<?= e(route('klien.tenders.award', [$rt['id'], $topBid['id']])) ?>" data-confirm="<?= e('Tetapkan ' . $topBid['company_name'] . ' sebagai pemenang tender dan terbitkan Kontrak SPK?') ?>" onsubmit="return confirm(this.dataset.confirm)" style="display:inline-flex;flex-direction:column;gap:.4rem;min-width:190px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="redirect_to" value="payments">
                                    <select name="payment_scheme_id" class="select select-sm">
                                        <?php foreach ($schemes as $sc): ?><option value="<?= (int) $sc['id'] ?>"><?= e($sc['name']) ?></option><?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm btn-block">Tetapkan &amp; Buat Tagihan</button>
                                    <?php if (count($rt['bids']) > 1): ?>
                                        <a href="<?= e(route('klien.tenders.compare', $rt['id'])) ?>" class="btn btn-outline btn-sm btn-block">Bandingkan (<?= count($rt['bids']) ?>)</a>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($readyToAcceptBookings as $rb): ?>
                        <tr>
                            <td><div class="cell-title"><?= e($rb['project_title']) ?></div><div class="cell-sub mono"><?= e($rb['booking_number']) ?> · Direct Booking</div></td>
                            <td data-label="Kontraktor"><div class="cell-title"><?= e($rb['company_name']) ?></div><div class="cell-sub">Durasi <?= (int) $rb['quoted_duration_days'] ?> hari</div></td>
                            <td class="right num" data-label="Nilai"><strong><?= e(rupiah($rb['quoted_price'])) ?></strong></td>
                            <td class="right" data-label="Aksi">
                                <form method="POST" action="<?= e(route('klien.bookings.accept', $rb['id'])) ?>" style="display:inline-flex;flex-direction:column;gap:.4rem;min-width:190px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="redirect_to" value="payments">
                                    <input type="hidden" name="expected_quoted_price" value="<?= e((string) $rb['quoted_price']) ?>">
                                    <input type="hidden" name="expected_quoted_at" value="<?= e((string) ($rb['quoted_at'] ?? '')) ?>">
                                    <select name="payment_scheme_id" class="select select-sm">
                                        <?php foreach ($schemes as $sc): ?><option value="<?= (int) $sc['id'] ?>"><?= e($sc['name']) ?></option><?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm btn-block">Setujui &amp; Buat Tagihan</button>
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
    <div class="card-header">
        <div><h3>Daftar Tagihan &amp; Invoice Termin</h3><p class="small muted">Pembayaran disalurkan ke rekening Escrow MyTender melalui Midtrans</p></div>
        <div style="display:flex;gap:.5rem;">
            <a href="<?= e(route('public.transparency')) ?>" class="btn btn-outline btn-sm">Transparansi Escrow</a>
            <a href="<?= e(route('klien.projects.index')) ?>" class="btn btn-outline btn-sm">Proyek Saya</a>
        </div>
    </div>
    <?php if (empty($invoices)): ?>
        <div class="card-empty">Belum ada tagihan termin untuk proyek Anda.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead>
                    <tr>
                        <th>Invoice &amp; Termin</th>
                        <th>Proyek &amp; Kontraktor</th>
                        <th>Jatuh Tempo</th>
                        <th class="right">Nominal Tagihan</th>
                        <th>Status</th>
                        <th class="right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $inv): ?>
                        <?php $isUnpaid = in_array($inv['status'], ['unpaid', 'overdue'], true); ?>
                        <tr>
                            <td><div class="mono" style="font-weight:700;"><?= e($inv['invoice_number']) ?></div><div class="cell-sub"><?= e($inv['milestone_name'] ?: ($inv['addendum_title'] ? 'Addendum: ' . $inv['addendum_title'] : 'Tagihan Kontrak')) ?></div></td>
                            <td data-label="Proyek"><div class="cell-title"><?= e($inv['project_title']) ?></div><div class="cell-sub"><span class="mono"><?= e($inv['contract_number']) ?></span> &middot; <?= e($inv['company_name'] ?? '-') ?></div></td>
                            <td class="small" data-label="Jatuh Tempo"><?= $inv['status'] === 'paid' && $inv['paid_at'] ? '<span style="color:var(--emerald);font-weight:600;">Dibayar ' . e(tgl($inv['paid_at'])) . '</span>' : e(tgl($inv['due_date'])) ?></td>
                            <td class="right num" data-label="Nominal"><strong><?= e(rupiah($inv['total_amount'])) ?></strong></td>
                            <td data-label="Status">
                                <?= status_badge((string) $inv['status'], 'invoice') ?>
                                <?php if ($isUnpaid && !empty($inv['latest_midtrans'])): ?>
                                    <div class="cell-sub">Midtrans: <?= e(strtoupper((string) $inv['latest_midtrans']['transaction_status'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="right" data-label="Aksi" style="vertical-align:middle;">
                                <div style="display:inline-flex;flex-direction:column;gap:.4rem;align-items:stretch;min-width:158px;">
                                    <?php if ($isUnpaid): ?>
                                        <?php if ((string) ($inv['contract_status'] ?? '') === 'pending_signature'): ?>
                                            <a href="<?= e(route('projects.room', [$inv['project_code'], 'tab' => 'milestone'])) ?>" class="btn btn-outline-amber btn-sm btn-block">TTD SPK Terlebih Dahulu</a>
                                        <?php elseif ($hasMidtransSnap): ?>
                                            <button type="button" class="btn btn-primary btn-sm btn-block" data-snap-url="<?= e(route('projects.invoices.snap', [$inv['project_code'], $inv['id']])) ?>" data-sync-url="<?= e(route('projects.invoices.sync', [$inv['project_code'], $inv['id']])) ?>" onclick="payWithMidtransSnap(this)">Bayar via Midtrans</button>
                                        <?php elseif (config('app.env') === 'local' && !config('midtrans.is_production') && config('midtrans.allow_simulation')): ?>
                                            <form method="POST" action="<?= e(route('projects.invoices.pay', [$inv['project_code'], $inv['id']])) ?>" style="margin:0;width:100%;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="redirect_to" value="payments">
                                                <button type="submit" class="btn btn-primary btn-sm btn-block">Bayar Simulasi Lokal</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="badge badge-amber" title="Konfigurasikan MIDTRANS_CLIENT_KEY &amp; MIDTRANS_SERVER_KEY di .env">Midtrans belum dikonfigurasi</span>
                                        <?php endif; ?>
                                        <?php if (!empty($inv['latest_midtrans'])): ?>
                                            <form method="POST" action="<?= e(route('projects.invoices.sync', [$inv['project_code'], $inv['id']])) ?>" style="margin:0;width:100%;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="order_id" value="<?= e($inv['latest_midtrans']['order_id']) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm btn-block">Cek Status Midtrans</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif ($inv['status'] === 'paid'): ?>
                                        <a href="<?= e(route('projects.print', [$inv['project_code'], 'kwitansi', $inv['id']])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm btn-block">Cetak Kwitansi</a>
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
    <div class="card-header"><h3>Mutasi Buku Besar Escrow</h3></div>
    <?php if (empty($escrowTransactions)): ?>
        <div class="card-empty">Belum ada mutasi dana Escrow.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--mobile-cards">
                <thead><tr><th>Kode</th><th>Proyek</th><th>Keterangan</th><th class="right">Nominal</th><th class="right">Saldo Akhir</th></tr></thead>
                <tbody>
                    <?php foreach ($escrowTransactions as $tx): ?>
                        <tr>
                            <td class="mono small"><?= e($tx['transaction_code']) ?><div class="cell-sub"><?= e(tgl($tx['created_at'], true)) ?></div></td>
                            <td class="small" data-label="Proyek"><?= e($tx['project_title']) ?><div class="cell-sub mono"><?= e($tx['contract_number']) ?></div></td>
                            <td class="small" data-label="Keterangan"><?= e($tx['description'] ?? '-') ?></td>
                            <td class="right num" data-label="Nominal" style="color:<?= $tx['direction'] === 'credit' ? 'var(--emerald)' : 'var(--rose)' ?>;font-weight:700;">
                                <?= $tx['direction'] === 'credit' ? '+' : '-' ?><?= e(rupiah($tx['amount'])) ?>
                            </td>
                            <td class="right num" data-label="Saldo Akhir"><strong><?= e(rupiah($tx['balance_after'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php View::endSection(); ?>

<?php if ($hasMidtransSnap): ?>
    <?php View::startPush('scripts'); ?>
    <script src="<?= e($snapJsUrl) ?>" data-client-key="<?= e((string) config('midtrans.client_key')) ?>"></script>
    <script>
        function syncMidtransOrder(syncUrl, orderId) {
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            fetch(syncUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ order_id: orderId })
            }).finally(function () { window.location.reload(); });
        }
        async function payWithMidtransSnap(btn) {
            var snapUrl = btn ? btn.getAttribute('data-snap-url') : '';
            var syncUrl = btn ? btn.getAttribute('data-sync-url') : '';
            if (!snapUrl || !syncUrl) return;
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            var origText = btn ? btn.innerText : '';
            if (btn) { btn.disabled = true; btn.innerText = 'Memuat Midtrans...'; }
            try {
                var resp = await fetch(snapUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                var json = await resp.json();
                if (!resp.ok || !json.success || !json.data || !json.data.snap_token) {
                    alert(json.message || 'Gagal membuka Midtrans Snap.');
                    return;
                }
                var token = json.data.snap_token, orderId = json.data.order_id;
                if (typeof window.snap !== 'undefined') {
                    window.snap.pay(token, {
                        onSuccess: function () { syncMidtransOrder(syncUrl, orderId); },
                        onPending: function () { syncMidtransOrder(syncUrl, orderId); },
                        onError: function () { alert('Pembayaran gagal diproses.'); },
                        onClose: function () { syncMidtransOrder(syncUrl, orderId); }
                    });
                } else if (json.data.redirect_url && /^https:\/\//i.test(String(json.data.redirect_url))) {
                    window.open(json.data.redirect_url, '_blank', 'noopener,noreferrer');
                    window.location.reload();
                }
            } catch (e) {
                alert('Terjadi kesalahan jaringan saat menghubungi Midtrans.');
            } finally {
                if (btn) { btn.disabled = false; btn.innerText = origText; }
            }
        }
    </script>
    <?php View::endPush(); ?>
<?php endif; ?>
