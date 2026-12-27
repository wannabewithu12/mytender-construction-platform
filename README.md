<p align="center">
  <img src="public/images/og-mytender.png" alt="MyTender — Platform E-Tender & Escrow Konstruksi" width="720">
</p>

# MyTender — Platform E-Tender, Direct Booking & Escrow Konstruksi

**Live Website:** [https://mytender.web.id](https://mytender.web.id)

**MyTender** adalah platform web marketplace jasa konstruksi berbasis **100% Pure PHP 8.3+ Native OOP MVC** (tanpa framework & tanpa dependensi `vendor/`) dan **MySQL 8 / MariaDB** yang mempertemukan **Klien (Pemilik Proyek)** dengan **Kontraktor Terverifikasi** melalui skema **Open Tender (*sealed-bid*)**, **Direct Booking**, serta pengamanan dana **Escrow Milestone Gate**.

---

## Ringkasan Fitur Berdasarkan SRS

| Peran / Modul | Fitur Utama |
|---|---|
| **Publik** | Bursa Tender aktif, Katalog Kontraktor terverifikasi, Kalkulator Estimasi Biaya Bangun (`ALG-01`), Transparansi Escrow publik, Multi-bahasa (`ID`, `EN`, `JA`, `ZH`), tema Light/Dark |
| **Klien** | Pengajuan Proyek & Open Tender (Peta Leaflet + *auto-fill* alamat Nominatim), *Aanwijzing*, Komparasi & Penetapan Pemenang Tender (`ALG-05`), *Direct Booking*, TTD Digital SPK, Pembayaran Termin ke Escrow via Midtrans Snap, Review Progres & Persetujuan Milestone, Addendum Dua Arah, BAST, Ulasan & Sengketa |
| **Kontraktor** | Profil Perusahaan & Verifikasi Legalitas (NIB, SIUJK, SBU, NPWP), Portofolio & Layanan, Pengiriman Penawaran RAB (*Sealed Bid*), Respon & Survei *Direct Booking*, Laporan Progres Lapangan + Foto Bukti, Klaim Termin, Addendum & BAST |
| **Admin** | Moderasi Publikasi Tender, Verifikasi Legalitas Kontraktor, Pencairan Escrow (`ALG-08` & `ALG-09`: Termin, Addendum, Pelepasan Retensi 5%), Resolusi Sengketa (*Dispute*), Manajemen Pengguna, Audit Trail, dan Pengaturan Kebijakan Platform |
| **Ruang Proyek (6 Tab)** | 1) Milestone & SPK · 2) Log Progres · 3) Pembayaran & Escrow · 4) Addendum · 5) Project Vault (Arsip Dokumen) · 6) Chat, BAST, Ulasan & Sengketa |

---

## Alur Kerja & Algoritma Inti (SRS)

```text
1. Pengajuan Proyek / Booking  →  2. Moderasi & Evaluasi RAB  →  3. Kontrak SPK & Deposit Escrow
   →  4. Laporan Progres & Persetujuan Milestone  →  5. Pencairan Dana, BAST & Pelepasan Retensi
```

- **`ALG-01` — Estimasi Biaya Konstruksi:** Perhitungan estimasi RAB berdasarkan luas bangunan, jumlah lantai, spesialisasi, wilayah, dan kelas material (`cost_rates`).
- **`ALG-05` — Penetapan Pemenang Atomik:** Penguncian baris (*row-level lock*) saat menetapkan pemenang tender / menyetujui *Direct Booking* agar bebas *race condition*.
- **`ALG-06` — Pembentukan Termin & Invoice:** Generasi jadwal termin otomatis dengan penyerapan residu pembulatan pada termin akhir serta penerbitan invoice Termin 1.
- **`ALG-08` — Perhitungan Pencairan Bersih:** `net_amount = gross_amount - retention_deducted - platform_fee` (default retensi 5% selama 30 hari, fee platform 2,5%).
- **`ALG-09` & `ALG-10` — Buku Besar Escrow Idempoten:** Pencatatan mutasi kredit/debit Escrow secara atomik dengan penguncian kontrak (`FOR UPDATE`) dan pencegahan *double settlement*.

---

## Integrasi API & Keamanan

- **Midtrans Snap & Status API v2:** Pembayaran termin/addendum ke Escrow + Webhook `POST /api/v1/webhooks/midtrans` dengan verifikasi tanda tangan **SHA-512** (*timing-safe*) dan *auto-hold* kontrak saat *refund*.
- **Brevo / Resend Email API + OTP Login:** Pengiriman **OTP Login 6 digit** (berlaku 5 menit, berlaku untuk login Email/Sandi maupun Google OAuth), verifikasi email registrasi, reset kata sandi, dan notifikasi transaksi.
- **Google OAuth 2.0 (PKCE S256):** Login & pendaftaran akun cepat dengan akun Google.
- **Leaflet + OpenStreetMap + Nominatim:** Pemilihan titik koordinat proyek dengan pengisian otomatis Provinsi, Kabupaten/Kota, dan Alamat Lengkap.
- **Fonnte WhatsApp API *(Opsional)*:** Notifikasi status tender, pembayaran, dan pencairan ke WhatsApp pengguna.
- **Keamanan Aplikasi:** PDO Prepared Statements, CSRF protection, Rate Limiter 3-lapis, Content Security Policy (CSP), HSTS, pelacakan & pencabutan sesi perangkat (*fail-closed*), re-encode gambar via GD, serta *Audit Trail*.

---

## Tech Stack & Struktur Proyek

- **Backend:** PHP 8.3+ Native OOP MVC (PSR-4 Autoloader internal, tanpa framework/Composer)
- **Database:** MySQL 8.0+ / MariaDB 10.11+ (47 tabel + indeks komposit)
- **Frontend:** Native PHP Templates, Responsive CSS (Light/Dark), Leaflet.js, Midtrans Snap.js

```text
mytender/
├── app/            # Controllers (Public, Auth, Client, Contractor, Admin, ProjectRoom, Api) & Services
├── bin/            # CLI scripts (dev-router.php, create-admin.php, cron.php)
├── config/         # Konfigurasi aplikasi, DB, Midtrans, Google OAuth, Mail, Fonnte, Map
├── core/           # Autoloader, Env, Database, Session, Auth, RateLimiter, Request, Response, Router, Validator, View
├── database/       # schema.sql, seed_reference.sql, seed_dummy_users.sql
├── lang/           # Kamus multi-bahasa (id, en, ja, zh)
├── public/         # Front controller (index.php), CSS, JS, images, favicon, robots.txt, sitemap.xml
├── routes/         # web.php & api.php
├── storage/        # Project Vault privat, unggahan publik, sesi, dan log harian
└── views/          # Template antarmuka PHP Native
```

---

## Akun Dummy (Pengujian / Demo)

Data akun demo tersedia pada [database/seed_dummy_users.sql](database/seed_dummy_users.sql) (seluruh email sudah berstatus *verified* dan profil Kontraktor demo sudah berstatus *verified* dengan rekening bank aktif):

| Role | Nama Akun | Email | Status Profil |
|---|---|---|---|
| **Admin** | Admin MyTender | `admin@mytender.web.id` | Aktif (Super Admin) |
| **Klien** | Budi Santoso (Klien Demo) | `klien@mytender.web.id` | Email Terverifikasi |
| **Kontraktor** | PT Karya Mandiri Nusantara | `kontraktor@mytender.web.id` | Badan Usaha Terverifikasi (`verified`) |

> **Catatan Pengujian:**
> - Impor `database/seed_dummy_users.sql` setelah `schema.sql` dan `seed_reference.sql` jika ingin memakai 3 akun dummy di atas.
> - Ketiga akun dummy (`admin@mytender.web.id`, `klien@mytender.web.id`, `kontraktor@mytender.web.id`) mendapat **pengecualian OTP login** agar dapat langsung digunakan untuk pengujian/demo. Seluruh akun non-dummy (termasuk login Google OAuth dan pendaftaran baru) tetap wajib verifikasi **OTP 6 digit via Email**.
> - **Keamanan Produksi:** Nonaktifkan, hapus, atau atur `LOGIN_OTP_EXEMPT_EMAILS` pada `.env` serta ganti kata sandi seluruh akun dummy sebelum aplikasi digunakan secara komersial.

---

## Instalasi Lokal (Windows / Laragon / PHP 8.3+)

1. Buat database dan impor skema serta data referensi:
   ```powershell
   mysql -u root -e "CREATE DATABASE mytender CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root mytender < database/schema.sql
   mysql -u root mytender < database/seed_reference.sql
   # Opsional: impor 3 akun dummy
   mysql -u root mytender < database/seed_dummy_users.sql
   # Atau buat akun Admin khusus via CLI
   php bin/create-admin.php --email=admin@mytender.local --name="Administrator MyTender" --password="SandiAdminKuat123!"
   ```
2. Salin `.env.example` menjadi `.env`, lalu sesuaikan kredensial `DB_*`, `APP_URL`, `MIDTRANS_*`, `BREVO_API_KEY`, dan `GOOGLE_*`.
3. Jalankan server pengembangan lokal:
   ```powershell
   php -S 127.0.0.1:8000 -t public bin/dev-router.php
   ```
4. Akses `http://127.0.0.1:8000`.

---

## Deployment Produksi (cPanel / Apache / Nginx)

1. Konfigurasikan `.env` produksi (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda`, kredensial DB, Midtrans, Brevo/Resend, dan Google OAuth).
2. Arahkan *DocumentRoot* ke `public/` (atau gunakan `.htaccess` root bawaan untuk shared hosting/cPanel).
3. Daftarkan URL Webhook di Dashboard Midtrans: `https://domain-anda/api/v1/webhooks/midtrans`.
4. Daftarkan *Authorized Redirect URI* di Google Cloud Console: `https://domain-anda/auth/google/callback`.
5. Pasang Cron pemeliharaan setiap 15 menit:
   ```cron
   */15 * * * * /usr/bin/php /path/ke/mytender/bin/cron.php >> /path/ke/mytender/storage/logs/cron.log 2>&1
   ```
6. Verifikasi kesiapan server melalui endpoint `GET /api/v1/health/ready`.
