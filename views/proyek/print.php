<?php
$docTitle = match ($type) {
    'spk'                => 'Surat Perjanjian Kerja (SPK) — ' . $contract['contract_number'],
    'kwitansi', 'receipt' => 'Kwitansi Pembayaran Escrow — ' . ($invoice['invoice_number'] ?? $contract['contract_number']),
    'bast'               => 'Berita Acara Serah Terima (BAST) — ' . $contract['contract_number'],
    default              => 'Dokumen Resmi MyTender',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; background: #e2e8f0; margin: 0; padding: 24px; line-height: 1.5; font-size: 13px; }
        .toolbar { max-width: 210mm; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; }
        .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 13px; }
        .btn-primary { background: #ea580c; border-color: #ea580c; color: #fff; }
        .sheet { max-width: 210mm; min-height: 280mm; margin: 0 auto; background: #fff; padding: 22mm 20mm; box-shadow: 0 10px 30px rgba(15, 23, 42, .12); }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { font-size: 20px; font-weight: 800; color: #0f172a; letter-spacing: -.02em; }
        .brand span { color: #ea580c; }
        .meta { text-align: right; font-size: 11.5px; color: #475569; }
        h1 { text-align: center; font-size: 16px; text-transform: uppercase; letter-spacing: .04em; margin: 14px 0 4px; }
        .doc-no { text-align: center; font-family: Consolas, monospace; font-size: 12px; color: #475569; margin-bottom: 18px; }
        .box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px 14px; margin-bottom: 14px; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 9px; text-align: left; font-size: 12px; }
        th { background: #f1f5f9; font-weight: 700; }
        .right { text-align: right; }
        .mono { font-family: Consolas, monospace; }
        .stamp { display: inline-block; border: 2px solid #059669; color: #059669; font-weight: 800; padding: 4px 12px; border-radius: 4px; text-transform: uppercase; letter-spacing: .08em; font-size: 12px; }
        .sigs { display: grid; grid-template-columns: 1fr 1fr; gap: 36px; margin-top: 32px; text-align: center; }
        .sig-line { margin-top: 52px; border-top: 1px solid #334155; padding-top: 6px; font-weight: 700; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; margin: 0; padding: 14mm 16mm; max-width: 100%; min-height: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?= e(route('projects.room', $project['code'])) ?>" class="btn">&larr; Kembali ke Ruang Proyek</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF (A4)</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <div class="brand">My<span>Tender</span></div>
                <div style="font-size:11px;color:#475569;">Platform Pengadaan Konstruksi &amp; Escrow Milestone Gate</div>
            </div>
            <div class="meta">
                <div><strong>Kode Proyek:</strong> <span class="mono"><?= e($project['code']) ?></span></div>
                <div><strong>Kontrak:</strong> <span class="mono"><?= e($contract['contract_number']) ?></span></div>
                <div>Dicetak: <?= e(date('d/m/Y H:i')) ?> WIB</div>
            </div>
        </div>

        <?php if ($type === 'spk'): ?>
            <h1>Surat Perjanjian Kerja (SPK) Konstruksi</h1>
            <div class="doc-no">Nomor: <?= e($contract['contract_number']) ?></div>

            <div class="grid-2 box">
                <div>
                    <div style="font-weight:700;margin-bottom:4px;">PIHAK PERTAMA (Pemilik Proyek)</div>
                    <div>Nama: <strong><?= e($project['client_name']) ?></strong></div>
                    <div>Email: <?= e($project['client_email']) ?></div>
                    <div>Telepon: <?= e($project['client_phone'] ?: '-') ?></div>
                </div>
                <div>
                    <div style="font-weight:700;margin-bottom:4px;">PIHAK KEDUA (Kontraktor Pelaksana)</div>
                    <div>Perusahaan: <strong><?= e($contract['company_name']) ?> (<?= e($contract['business_entity']) ?>)</strong></div>
                    <div>NIB / NPWP: <span class="mono"><?= e($contract['nib'] ?: '-') ?> / <?= e($contract['npwp'] ?: '-') ?></span></div>
                    <div>Alamat: <?= e($contract['contractor_address'] ?: '-') ?></div>
                </div>
            </div>

            <div class="box">
                <div><strong>Objek Pekerjaan:</strong> <?= e($project['title']) ?></div>
                <div><strong>Lokasi Proyek:</strong> <?= e(($project['address'] ?: '-') . ', ' . ($project['regency_name'] ?: '') . ' ' . ($project['province_name'] ?: '')) ?></div>
                <div><strong>Nilai Kontrak Aktif:</strong> <strong><?= e(rupiah($contract['current_value'])) ?></strong> (Nilai Awal: <?= e(rupiah($contract['original_value'])) ?>)</div>
                <div><strong>Jangka Waktu Pelaksanaan:</strong> <?= (int) $contract['current_duration_days'] ?> hari kalender (<?= e(tgl($contract['start_date'])) ?> s/d <?= e(tgl($contract['end_date'])) ?>)</div>
                <div><strong>Ketentuan Escrow:</strong> Seluruh pembayaran termin wajib melalui Rekening Escrow MyTender. Biaya layanan platform sebesar <?= e((string) $contract['platform_fee_percent']) ?>% dan dana retensi pemeliharaan sebesar <?= e((string) $contract['retention_percent']) ?>% selama <?= (int) $contract['retention_days'] ?> hari pasca BAST I (PHO).</div>
            </div>

            <h3 style="margin:12px 0 6px;font-size:13px;">Jadwal Pembayaran Termin (Milestone Gate)</h3>
            <table>
                <thead><tr><th>No</th><th>Tahap Termin</th><th class="right">Target Progres</th><th class="right">Persentase</th><th class="right">Nominal (Rp)</th></tr></thead>
                <tbody>
                    <?php foreach ($milestones as $m): ?>
                        <tr>
                            <td><?= (int) $m['sequence'] ?></td>
                            <td><?= e($m['name']) ?></td>
                            <td class="right"><?= number_format((float) $m['progress_target_percent'], 0) ?>%</td>
                            <td class="right"><?= number_format((float) $m['percentage'], 1) ?>%</td>
                            <td class="right mono"><?= e(rupiah($m['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="sigs">
                <div>
                    <div>Pihak Pertama (Pemilik Proyek)</div>
                    <div class="sig-line"><?= e($project['client_name']) ?></div>
                    <div style="font-size:11px;color:#475569;"><?= !empty($contract['client_signed_at']) ? 'TTD Digital: ' . e(tgl($contract['client_signed_at'], true)) : 'Belum ditandatangani' ?></div>
                </div>
                <div>
                    <div>Pihak Kedua (Kontraktor Pelaksana)</div>
                    <div class="sig-line"><?= e($contract['company_name']) ?></div>
                    <div style="font-size:11px;color:#475569;"><?= !empty($contract['contractor_signed_at']) ? 'TTD Digital: ' . e(tgl($contract['contractor_signed_at'], true)) : 'Belum ditandatangani' ?></div>
                </div>
            </div>

        <?php elseif ($type === 'kwitansi' || $type === 'receipt'): ?>
            <h1>Kwitansi Pembayaran Escrow</h1>
            <div class="doc-no">Nomor Invoice: <?= e($invoice['invoice_number'] ?? '-') ?></div>

            <div class="box">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                    <div><strong>Diterima Dari:</strong> <?= e($project['client_name']) ?></div>
                    <?php if ($invoice && $invoice['status'] === 'paid'): ?><span class="stamp">Lunas &middot; Escrow Terverifikasi</span><?php endif; ?>
                </div>
                <table>
                    <tbody>
                        <tr><th style="width:200px;">Judul Proyek</th><td><?= e($project['title']) ?> (<span class="mono"><?= e($project['code']) ?></span>)</td></tr>
                        <tr><th>Kontrak SPK</th><td class="mono"><?= e($contract['contract_number']) ?></td></tr>
                        <tr><th>Kontraktor Pelaksana</th><td><?= e($contract['company_name']) ?></td></tr>
                        <tr><th>Tanggal Terbit / Bayar</th><td><?= e($invoice ? tgl($invoice['issued_at']) : '-') ?> / <strong><?= e($invoice && $invoice['paid_at'] ? tgl($invoice['paid_at'], true) : 'Belum Lunas') ?></strong></td></tr>
                        <tr><th>Nominal Pembayaran</th><td class="mono" style="font-size:16px;font-weight:800;"><?= e($invoice ? rupiah($invoice['total_amount']) : '-') ?></td></tr>
                    </tbody>
                </table>
                <p style="font-size:11.5px;color:#475569;margin-bottom:0;">Kwitansi ini diterbitkan secara elektronik oleh Sistem Escrow MyTender dan merupakan bukti sah penerimaan dana yang ditahan pada Rekening Escrow sampai termin pekerjaan disetujui.</p>
            </div>

        <?php else: /* bast */ ?>
            <?php
            $hasPendingBast = false;
            $latestBast = null;
            foreach ($handovers as $hItem) {
                if ((string) ($hItem['status'] ?? '') !== 'signed') {
                    $hasPendingBast = true;
                }
                $latestBast = $hItem;
            }
            ?>
            <h1>Berita Acara Serah Terima Pekerjaan (BAST)</h1>
            <div class="doc-no">Kontrak: <?= e($contract['contract_number']) ?></div>

            <?php if (!empty($handovers)): ?>
                <div class="box" style="background:<?= $hasPendingBast ? '#fffbeb' : '#ecfdf5' ?>;border-color:<?= $hasPendingBast ? '#f59e0b' : '#10b981' ?>;">
                    <strong>Status Dokumen BAST:</strong>
                    <?= $hasPendingBast
                        ? 'DRAF — MENUNGGU TANDA TANGAN PIHAK LAWAN (belum final)'
                        : 'SAH · DITANDATANGANI DIGITAL OLEH KEDUA PIHAK' ?>
                </div>
            <?php endif; ?>

            <div class="box">
                <div><strong>Proyek:</strong> <?= e($project['title']) ?> (<span class="mono"><?= e($project['code']) ?></span>)</div>
                <div><strong>Pemilik Proyek:</strong> <?= e($project['client_name']) ?></div>
                <div><strong>Kontraktor:</strong> <?= e($contract['company_name']) ?></div>
                <div><strong>Progres Akhir Tercatat:</strong> <?= number_format((float) $contract['overall_progress'], 1) ?>%</div>
            </div>

            <?php if (empty($handovers)): ?>
                <div class="box">Belum ada Berita Acara Serah Terima (PHO/FHO) yang diterbitkan.</div>
            <?php else: ?>
                <table>
                    <thead><tr><th>Nomor BAST</th><th>Jenis</th><th>Tanggal</th><th>Status &amp; TTD Digital</th><th>Catatan Pemeriksaan &amp; Cacat Mutu</th></tr></thead>
                    <tbody>
                        <?php foreach ($handovers as $h): ?>
                            <?php $hSigned = (string) ($h['status'] ?? '') === 'signed'; ?>
                            <tr>
                                <td class="mono"><strong><?= e($h['bast_number']) ?></strong></td>
                                <td><?= e(strtoupper((string) $h['type'])) ?></td>
                                <td><?= e(tgl($h['inspection_date'])) ?></td>
                                <td>
                                    <strong><?= $hSigned ? 'Ditandatangani Kedua Pihak' : 'Menunggu TTD Pihak Lawan' ?></strong><br>
                                    <span style="font-size:11px;color:#475569;">
                                        Klien: <?= !empty($h['client_signed_at']) ? e(tgl($h['client_signed_at'], true)) : 'Belum' ?><br>
                                        Kontraktor: <?= !empty($h['contractor_signed_at']) ? e(tgl($h['contractor_signed_at'], true)) : 'Belum' ?>
                                    </span>
                                </td>
                                <td><?= nl2br(e($h['defect_notes'] ?: '-')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <div class="sigs">
                <div>
                    <div>Pihak Pertama (Pemilik Proyek)</div>
                    <div class="sig-line">
                        <?= e($project['client_name']) ?><br>
                        <small><?= !empty($latestBast['client_signed_at']) ? 'TTD Digital: ' . e(tgl($latestBast['client_signed_at'], true)) : 'Belum ditandatangani' ?></small>
                    </div>
                </div>
                <div>
                    <div>Pihak Kedua (Kontraktor Pelaksana)</div>
                    <div class="sig-line">
                        <?= e($contract['company_name']) ?><br>
                        <small><?= !empty($latestBast['contractor_signed_at']) ? 'TTD Digital: ' . e(tgl($latestBast['contractor_signed_at'], true)) : 'Belum ditandatangani' ?></small>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
