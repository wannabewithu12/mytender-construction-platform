<?php
use Core\View;

View::extend('layouts.public');
View::startSection('title', 'Kebijakan Privasi');
View::startSection('content');
?>
<div class="card card-body prose" style="max-width:860px;margin:0 auto;">
    <h2>Kebijakan Privasi MyTender</h2>
    <p class="small muted">Komitmen perlindungan data pribadi pengguna sesuai prinsip UU PDP No. 27 Tahun 2022.</p>
    <h3>1. Data yang Dikumpulkan</h3>
    <p>Kami mengumpulkan data identitas akun (nama, email, nomor WhatsApp), profil usaha dan dokumen legalitas kontraktor, dokumen proyek (Project Vault), serta data perangkat sesi untuk keamanan akun.</p>
    <h3>2. Penyimpanan &amp; Keamanan</h3>
    <p>Kata sandi disimpan menggunakan hash satu arah (bcrypt). Dokumen legalitas dan berkas Project Vault disimpan di direktori privat di luar folder publik, diverifikasi dengan hash SHA-256, dan hanya dapat diunduh melalui otorisasi server.</p>
</div>
<?php View::endSection(); ?>
