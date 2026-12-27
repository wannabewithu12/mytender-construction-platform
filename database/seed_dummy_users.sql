-- =====================================================================
-- MyTender — Akun Dummy untuk 3 Role (Admin, Klien, Kontraktor)
-- Siap di-import di phpMyAdmin (MariaDB 10.11+ / MySQL 8.0+)
-- Catatan: Ganti password setelah uji coba selesai pada server produksi!
-- =====================================================================

START TRANSACTION;

-- 1. Insert 3 akun user (email sudah terverifikasi agar langsung bisa dipakai)
INSERT IGNORE INTO `users` (
    `name`, `email`, `phone`, `password`, `role`,
    `is_active`, `wa_notification_enabled`, `email_notification_enabled`,
    `email_verified_at`, `created_at`, `updated_at`
) VALUES
(
    'Admin MyTender',
    'admin@mytender.web.id',
    '6281100000001',
    '$2y$12$dTltiru1a9Xcm9m5SYuaHuSHsbXEVh7HAZeVahaRCRGPahUr0pjqu',
    'admin',
    1, 1, 1, NOW(), NOW(), NOW()
),
(
    'Budi Santoso (Klien Demo)',
    'klien@mytender.web.id',
    '6281100000002',
    '$2y$12$3KTdEhFXOHWndkEOrqtmtub9OEBJQ24rG6067PJb7mmaTumoGtU72',
    'client',
    1, 1, 1, NOW(), NOW(), NOW()
),
(
    'PT Karya Mandiri Nusantara',
    'kontraktor@mytender.web.id',
    '6281100000003',
    '$2y$12$jr1YFTKXUmAC0HfctWLbr.ArXpWRsatK5cGzRhIsEuwgNJ8ciay5.',
    'contractor',
    1, 1, 1, NOW(), NOW(), NOW()
);

-- Ambil ID masing-masing user
SET @admin_id := (SELECT `id` FROM `users` WHERE `email` = 'admin@mytender.web.id' LIMIT 1);
SET @client_id := (SELECT `id` FROM `users` WHERE `email` = 'klien@mytender.web.id' LIMIT 1);
SET @contractor_user_id := (SELECT `id` FROM `users` WHERE `email` = 'kontraktor@mytender.web.id' LIMIT 1);

-- 2. Profil Klien Demo
INSERT IGNORE INTO `client_profiles` (
    `user_id`, `client_type`, `company_name`, `address`,
    `province_id`, `regency_id`, `postal_code`, `created_at`, `updated_at`
) VALUES (
    @client_id,
    'individual',
    NULL,
    'Jl. Dago No. 123, Coblong, Kota Bandung',
    '32',
    '3273',
    '40135',
    NOW(),
    NOW()
);

-- 3. Profil Kontraktor Demo (status: verified & rekening lengkap agar bisa bid & pencairan)
INSERT IGNORE INTO `contractor_profiles` (
    `user_id`, `company_name`, `slug`, `business_entity`,
    `npwp`, `nib`, `business_qualification`, `description`,
    `established_year`, `employee_count`, `address`,
    `province_id`, `regency_id`, `latitude`, `longitude`,
    `bank_name`, `bank_account_number`, `bank_account_holder`,
    `verification_status`, `verification_submitted_at`, `verified_at`, `verified_by`,
    `rating_avg`, `rating_count`, `completed_projects_count`,
    `created_at`, `updated_at`
) VALUES (
    @contractor_user_id,
    'PT Karya Mandiri Nusantara',
    'pt-karya-mandiri-nusantara-demo',
    'PT',
    '01.234.567.8-423.000',
    '9120001234567',
    'menengah',
    'Kontraktor demo terverifikasi MyTender untuk pengujian Open Tender, Direct Booking, dan Escrow.',
    2018,
    25,
    'Jl. Soekarno-Hatta No. 456, Kota Bandung',
    '32',
    '3273',
    -6.9425000,
    107.6380000,
    'BCA',
    '1234567890',
    'PT Karya Mandiri Nusantara',
    'verified',
    NOW(),
    NOW(),
    @admin_id,
    4.80,
    1,
    1,
    NOW(),
    NOW()
);

SET @contractor_profile_id := (SELECT `id` FROM `contractor_profiles` WHERE `user_id` = @contractor_user_id LIMIT 1);

-- 4. Spesialisasi Kontraktor Demo (Bangun Rumah Tinggal)
INSERT IGNORE INTO `contractor_specializations` (
    `contractor_profile_id`, `specialization_id`, `years_experience`
) VALUES (
    @contractor_profile_id, 1, 6
);

COMMIT;
