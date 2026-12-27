# MyTender — Platform Pengadaan Konstruksi & Escrow Milestone Gate (Pure PHP Native OOP MVC)

**MyTender** adalah platform web marketplace jasa konstruksi, lelang tertutup (*sealed-bid Open Tender*), *Direct Booking*, dan sistem pembayaran **Escrow Milestone Gate** yang dibangun menggunakan **100% Pure PHP 8.3+ Native OOP MVC** (tanpa framework Laravel, tanpa `vendor/`, dan tanpa dependensi pihak ketiga) dengan basis data **MySQL 8.4 (PDO)** serta integrasi native cURL ke **Midtrans Snap API**, **Google OAuth 2.0 (PKCE S256)**, dan **Brevo / Resend Email API**.

---

## Arsitektur Direktori

```text
mytender/
├── bin/
│   ├── dev-router.php        # Router khusus PHP built-in server lokal (CLI-server only)
│   ├── create-admin.php      # CLI provisioning akun Super-Admin produksi
│   └── cron.php              # Scheduler pemeliharaan (overdue, reminder, expiry, pruning, log rotation)
├── config/
│   └── app.php               # Konfigurasi aplikasi, DB, Midtrans, Google OAuth, Mail, Fonnte
├── core/
│   ├── Autoloader.php        # Native PSR-4 spl_autoload_register (Core\ & App\)
│   ├── Env.php               # Parser .env (prioritas OS env > .env)
│   ├── Database.php          # Singleton PDO wrapper + nested savepoint transactions
│   ├── Session.php           # Session aman, CSRF token, flash messages & validation errors
│   ├── Auth.php              # Autentikasi, global ban/revoke check (fail-closed), idle timeout
│   ├── RateLimiter.php       # Rate limiter lintas-proses berbasis tabel `cache`
│   ├── Request.php           # HTTP request, trusted-proxy XFF/HTTPS, array-safe input
│   ├── Response.php          # HTML (+ AutoTranslate nonce-safe), JSON, CSP, HSTS, no-store
│   ├── Router.php            # Named routing, wildcard {path:.+}, middleware auth/guest/role
│   ├── Validator.php         # Validasi server-side (URL, phone_id, strict date, OLE2/OOXML ZIP)
│   ├── Translator.php        # Kamus multi-bahasa (ID, EN, JA, ZH)
│   ├── View.php              # Native PHP template engine
│   └── Helpers.php           # Helper global (rupiah, tgl, status_badge, hash_password, GD re-encode)
├── app/
│   ├── Controllers/          # Controller PublicSite, Storage, Auth, Client, Contractor, Admin, ProjectRoom, Api
│   └── Services/             # Contract, PaymentSettlement, EscrowDisbursement, MidtransSnap, Mail, GoogleAuth, Calculator, Audit, Notification, DeviceDetector, AutoTranslate
├── routes/
│   ├── web.php               # Rute publik, /storage/*, autentikasi, verifikasi email, Klien, Kontraktor, Admin, Ruang Proyek
│   └── api.php               # Webhook Midtrans SHA-512, Health Check, API Wilayah
├── views/                    # Template antarmuka murni PHP (.php)
├── public/
│   ├── index.php             # Front Controller tunggal (+ fatal shutdown handler)
│   ├── .htaccess             # Rewrite Apache + Options -Indexes + blokir dotfiles
│   ├── robots.txt            # Pemblokiran crawler pada rute privat/admin/API
│   ├── css/mytender.css      # Design system Light/Dark responsif
│   └── images/               # Aset visual hero & ilustrasi
├── database/
│   ├── schema.sql            # Skema produksi bersih 47 tabel MySQL + 9 indeks komposit
│   └── seed_reference.sql    # Data referensi master (wilayah, spesialisasi, tarif nasional, skema, settings)
├── storage/                  # Project Vault privat, legalitas, unggahan publik, logs harian
└── run_mytender.bat          # Skrip sekali klik menjalankan server lokal Windows (Laragon)
```

---

## Cara Menjalankan di Lokal (Windows / Laragon / PHP 8.3+)

1. Pastikan **MySQL 8+** berjalan dan impor skema + referensi bersih:
   ```powershell
   mysql -u root -e "CREATE DATABASE mytender CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root mytender < database/schema.sql
   mysql -u root mytender < database/seed_reference.sql
   php bin/create-admin.php --email=admin@mytender.local --name="Administrator MyTender" --password="SandiAdminKuat123!"
   ```
2. Salin `.env.example` menjadi `.env` dan sesuaikan `DB_*`, `APP_URL`, `MIDTRANS_*`, `GOOGLE_*`, dan `MAIL_*`.
3. Klik ganda `run_mytender.bat`, atau jalankan:
   ```powershell
   php -S 127.0.0.1:8000 -t public bin/dev-router.php
   ```
4. Buka `http://127.0.0.1:8000`.

---

## Panduan Deployment Produksi (Linux — Apache / Nginx)

1. **Arahkan DocumentRoot ke `public/`** (jangan pernah arahkan ke root proyek).
2. **Siapkan `.env` Produksi:**
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domainanda.id`
   - Gunakan user MySQL khusus dengan sandi kuat (bukan `root`).
   - Isi `TRUSTED_PROXIES` sesuai IP reverse proxy / Cloudflare Anda.
   - Pastikan kunci Midtrans seragam (`MIDTRANS_IS_PRODUCTION=true` + kunci & URL produksi, `MIDTRANS_ALLOW_SIMULATION=false`).
   - Aktifkan `MAIL_MAILER=api` dan isi `BREVO_API_KEY` atau `RESEND_API_KEY`.
   - Biarkan `GOOGLE_ALLOW_ADMIN_AUTOPROMOTE=false`; buat admin produksi hanya melalui `php bin/create-admin.php`.
3. **Aturan Wajib Nginx** (jika memakai Nginx selain Apache `.htaccess`):
   ```nginx
   root /var/www/mytender/public;
   index index.php;
   location ~ /\.(?!well-known).* { deny all; }
   location / { try_files $uri $uri/ /index.php?$query_string; }
   ```
4. **Daftarkan Cron Pemeliharaan** (`crontab -e`):
   ```cron
   */15 * * * * /usr/bin/php /var/www/mytender/bin/cron.php >> /var/www/mytender/storage/logs/cron.log 2>&1
   ```
5. **Izin Direktori:** pastikan `storage/` dapat ditulis oleh user web server (`www-data`) dengan izin `0750`.
