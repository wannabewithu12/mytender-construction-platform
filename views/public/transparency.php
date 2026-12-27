<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Transparansi Escrow & Kebijakan');
View::startSection('content');
?>
<div class="page-head">
    <div>
        <h2>Transparansi Kebijakan &amp; Metrik Escrow MyTender</h2>
        <p>Seluruh biaya layanan, ketentuan retensi, dan metrik rekening penampung terbuka untuk publik</p>
    </div>
</div>

<section class="stats" style="margin-bottom:1.5rem;">
    <?= stat_card('Total Dana Ditahan di Escrow', rupiah_short($metrics['escrow_held']), 'Saldo berjalan seluruh kontrak aktif', 'navy', 'wallet') ?>
    <?= stat_card('Total Dicairkan ke Kontraktor', rupiah_short($metrics['total_disbursed']), 'Dana bersih tersalurkan', 'emerald', 'check') ?>
    <?= stat_card('Kontraktor Terverifikasi', number_format($metrics['verified_contractors']), 'Lolos verifikasi legalitas', 'amber', 'shield') ?>
    <?= stat_card('Sengketa Terselesaikan', number_format($metrics['disputes_resolved']), 'Dimediasi oleh Admin Escrow', 'violet', 'scale') ?>
</section>

<div class="grid-main" style="margin-bottom:1.5rem;">
    <div class="card card-body">
        <h3 style="font-size:16px;margin-bottom:.75rem;">Simulator Pembayaran Bertahap &amp; Fee Platform</h3>
        <div class="field">
            <label for="sim-value">Contoh Nilai Kontrak Proyek (Rp)</label>
            <input id="sim-value" type="text" inputmode="numeric" data-rupiah value="100000000" class="input num" oninput="recalcTransparency()">
            <span class="field-hint">Ubah nominal (misal 100.000.000 atau 500.000.000) untuk melihat simulasi pencairan termin.</span>
        </div>

        <div class="table-wrap" style="margin-top:1rem;">
            <table class="table table--compact">
                <thead>
                    <tr>
                        <th>Tahap Termin</th>
                        <th class="right">Porsi</th>
                        <th class="right">Dibayar Klien</th>
                        <th class="right">Fee (<?= number_format($policy['platform_fee_percent'], 1, ',', '.') ?>%)</th>
                        <th class="right">Bersih Kontraktor</th>
                    </tr>
                </thead>
                <tbody id="sim-rows"></tbody>
            </table>
        </div>
        <?php $retDisplay = rtrim(rtrim(number_format((float) $policy['retention_percent'], 2, ',', '.'), '0'), ','); ?>
        <p class="small muted" style="margin-top:.75rem;">
            Catatan: Pada tahap serah terima (BAST I), sebesar <strong><?= e($retDisplay) ?>%</strong> dari total nilai kontrak ditahan sementara sebagai Dana Retensi selama <strong><?= (int) $policy['retention_days'] ?> hari</strong> masa pemeliharaan, dan dicairkan penuh setelah BAST II (FHO).
        </p>
    </div>

    <div class="card card-body">
        <h3 style="font-size:16px;margin-bottom:.75rem;">Parameter Kebijakan Aktif</h3>
        <ul style="margin:0;padding-left:1.15rem;display:grid;gap:.55rem;font-size:13.5px;">
            <li>Biaya layanan platform: <strong><?= number_format($policy['platform_fee_percent'], 1, ',', '.') ?>%</strong> per pencairan termin.</li>
            <li>Dana retensi pemeliharaan: <strong><?= e($retDisplay) ?>%</strong> ditahan selama <strong><?= (int) $policy['retention_days'] ?> hari</strong> setelah BAST I (PHO).</li>
            <li>Jatuh tempo invoice termin: <strong><?= (int) $policy['invoice_due_days'] ?> hari</strong> (pengingat H-<?= (int) $policy['reminder_days_before'] ?>).</li>
            <li>Batas waktu respons Direct Booking: <strong><?= (int) $policy['booking_response_hours'] ?> jam</strong>.</li>
            <li>Seluruh mutasi tercatat <em>append-only</em> pada tabel <code>escrow_transactions</code>.</li>
        </ul>
    </div>
</div>
<?php View::endSection(); ?>
<?php View::startPush('scripts'); ?>
<script>
    var simItems = <?= json_encode($simItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    var feePct = <?= (float) $policy['platform_fee_percent'] ?>;
    var retPct = <?= (float) $policy['retention_percent'] ?>;
    function fmtRp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function recalcTransparency() {
        var raw = String(document.getElementById('sim-value').value || '').replace(/[^0-9]/g, '');
        var val = Math.max(0, parseFloat(raw) || 0);
        var tbody = document.getElementById('sim-rows');
        tbody.textContent = '';
        simItems.forEach(function (item, idx) {
            var pct = parseFloat(item.percentage) || 0;
            var isHandover = !!item.is_handover || idx === simItems.length - 1;
            var gross = val * (pct / 100);
            var retHold = (isHandover && retPct > 0) ? Math.min(gross, val * (retPct / 100)) : 0;
            var disbGross = Math.max(0, gross - retHold);
            var fee = disbGross * (feePct / 100);
            var net = disbGross - fee;
            var tr = document.createElement('tr');
            var tdName = document.createElement('td');
            tdName.textContent = String(item.name || '');
            if (retHold > 0) {
                var sub = document.createElement('div');
                sub.className = 'cell-sub';
                sub.textContent = 'Tahan retensi ' + fmtRp(retHold) + ' (cair saat FHO)';
                tdName.appendChild(sub);
            }
            var tdPct = document.createElement('td');
            tdPct.className = 'right';
            tdPct.textContent = pct + '%';
            var tdGross = document.createElement('td');
            tdGross.className = 'right num';
            tdGross.textContent = fmtRp(gross);
            var tdFee = document.createElement('td');
            tdFee.className = 'right num';
            tdFee.textContent = fmtRp(fee);
            var tdNet = document.createElement('td');
            tdNet.className = 'right num';
            var strong = document.createElement('strong');
            strong.textContent = fmtRp(net);
            tdNet.appendChild(strong);
            tr.appendChild(tdName);
            tr.appendChild(tdPct);
            tr.appendChild(tdGross);
            tr.appendChild(tdFee);
            tr.appendChild(tdNet);
            tbody.appendChild(tr);
        });
    }
    document.addEventListener('DOMContentLoaded', recalcTransparency);
</script>
<?php View::endPush(); ?>
