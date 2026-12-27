<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Syarat & Ketentuan Penggunaan');
View::startSection('content');
?>
<div class="card card-body prose" style="max-width:860px;margin:0 auto;">
    <h2>Syarat &amp; Ketentuan Penggunaan MyTender</h2>
    <p class="small muted">Berlaku untuk seluruh pengguna (Klien, Kontraktor, dan Administrator) pada platform MyTender.</p>
    <h3>1. Ruang Lingkup Layanan</h3>
    <p>MyTender menyediakan sarana pengadaan jasa konstruksi melalui jalur Open Tender dan Direct Booking, pencatatan kontrak SPK digital, pembayaran bertahap berbasis Escrow (Milestone Gate), serta mediasi sengketa.</p>
    <h3>2. Kewajiban Pengguna &amp; Verifikasi</h3>
    <p>Kontraktor wajib melengkapi data badan usaha dan dokumen legalitas yang sah (NIB, SIUJK, SBU, NPWP, KTP Direktur) sebelum mengikuti tender. Akun yang terbukti melanggar ketentuan atau melakukan kecurangan dapat diblokir (banned) oleh Administrator.</p>
    <h3>3. Mekanisme Escrow, Biaya Layanan, dan Retensi</h3>
    <p>Pembayaran termin dari Klien ditahan pada rekening penampung Escrow dan hanya dicairkan setelah progres fisik disetujui Klien. Biaya layanan platform dan penahanan Dana Retensi mengikuti parameter kebijakan aktif yang tercantum di halaman Transparansi.</p>
</div>
<?php View::endSection(); ?>
