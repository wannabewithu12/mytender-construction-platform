-- MyTender PHP Native — Clean Production Schema
-- Generated automatically (tanpa data dev, tanpa PII, tanpa 8 tabel warisan Laravel)
-- Gunakan bersama database/seed_reference.sql dan bin/create-admin.php

SET NAMES utf8mb4;
SET TIME_ZONE = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
-- Table: `addenda`
DROP TABLE IF EXISTS `addenda`;
CREATE TABLE `addenda` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `addendum_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `requested_by` bigint unsigned NOT NULL,
  `requester_role` enum('client','contractor') COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('additional_work','reduced_work','time_extension','mixed') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `value_change` decimal(15,2) NOT NULL DEFAULT '0.00',
  `duration_change_days` int NOT NULL DEFAULT '0',
  `value_before` decimal(15,2) NOT NULL,
  `value_after` decimal(15,2) NOT NULL,
  `duration_before` smallint unsigned NOT NULL,
  `duration_after` smallint unsigned NOT NULL,
  `status` enum('draft','pending_approval','approved','rejected','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `responded_by` bigint unsigned DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  `response_notes` text COLLATE utf8mb4_unicode_ci,
  `applied_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `addenda_addendum_number_unique` (`addendum_number`),
  KEY `addenda_requested_by_foreign` (`requested_by`),
  KEY `addenda_responded_by_foreign` (`responded_by`),
  KEY `addenda_contract_status_idx` (`contract_id`,`status`),
  CONSTRAINT `addenda_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `addenda_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `addenda_responded_by_foreign` FOREIGN KEY (`responded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `audit_logs`
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `user_role` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `event` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_id` bigint unsigned NOT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_auditable_idx` (`auditable_type`,`auditable_id`),
  KEY `audit_logs_user_idx` (`user_id`,`created_at`),
  KEY `audit_logs_event_idx` (`event`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `bid_items`
DROP TABLE IF EXISTS `bid_items`;
CREATE TABLE `bid_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `bid_id` bigint unsigned NOT NULL,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `work_category` enum('preparation','structure','architecture','mep','finishing','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `volume` decimal(12,2) NOT NULL,
  `unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_price` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bid_items_bid_category_idx` (`bid_id`,`work_category`),
  CONSTRAINT `bid_items_bid_id_foreign` FOREIGN KEY (`bid_id`) REFERENCES `bids` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `bids`
DROP TABLE IF EXISTS `bids`;
CREATE TABLE `bids` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `bid_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tender_id` bigint unsigned NOT NULL,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `offered_price` decimal(15,2) NOT NULL,
  `duration_days` smallint unsigned NOT NULL,
  `proposed_start_date` date DEFAULT NULL,
  `warranty_days` smallint unsigned NOT NULL DEFAULT '30',
  `technical_proposal` text COLLATE utf8mb4_unicode_ci,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','submitted','withdrawn','shortlisted','won','lost','disqualified') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `submitted_at` timestamp NULL DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `evaluation_notes` text COLLATE utf8mb4_unicode_ci,
  `evaluated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bids_tender_contractor_unique` (`tender_id`,`contractor_profile_id`),
  UNIQUE KEY `bids_bid_number_unique` (`bid_number`),
  KEY `bids_tender_status_price_idx` (`tender_id`,`status`,`offered_price`),
  KEY `bids_contractor_status_idx` (`contractor_profile_id`,`status`),
  CONSTRAINT `bids_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`),
  CONSTRAINT `bids_tender_id_foreign` FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `bookings`
DROP TABLE IF EXISTS `bookings`;
CREATE TABLE `bookings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `booking_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `project_id` bigint unsigned NOT NULL,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `service_catalog_id` bigint unsigned DEFAULT NULL,
  `status` enum('requested','survey_scheduled','surveyed','quoted','accepted','declined','cancelled','expired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'requested',
  `client_message` text COLLATE utf8mb4_unicode_ci,
  `quoted_price` decimal(15,2) DEFAULT NULL,
  `quoted_duration_days` smallint unsigned DEFAULT NULL,
  `quotation_notes` text COLLATE utf8mb4_unicode_ci,
  `quoted_at` timestamp NULL DEFAULT NULL,
  `responded_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `cancel_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bookings_booking_number_unique` (`booking_number`),
  UNIQUE KEY `bookings_project_id_unique` (`project_id`),
  KEY `bookings_service_catalog_id_foreign` (`service_catalog_id`),
  KEY `bookings_contractor_status_idx` (`contractor_profile_id`,`status`),
  KEY `bookings_status_expiry_idx` (`status`,`expires_at`),
  CONSTRAINT `bookings_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`),
  CONSTRAINT `bookings_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bookings_service_catalog_id_foreign` FOREIGN KEY (`service_catalog_id`) REFERENCES `service_catalogs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `cache`
DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `client_profiles`
DROP TABLE IF EXISTS `client_profiles`;
CREATE TABLE `client_profiles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `client_type` enum('individual','company') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'individual',
  `company_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `province_id` char(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `regency_id` char(4) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district_id` char(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `postal_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_profiles_user_id_unique` (`user_id`),
  KEY `client_profiles_province_id_foreign` (`province_id`),
  KEY `client_profiles_regency_id_foreign` (`regency_id`),
  KEY `client_profiles_district_id_foreign` (`district_id`),
  CONSTRAINT `client_profiles_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `client_profiles_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `client_profiles_regency_id_foreign` FOREIGN KEY (`regency_id`) REFERENCES `regencies` (`id`),
  CONSTRAINT `client_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `contractor_documents`
DROP TABLE IF EXISTS `contractor_documents`;
CREATE TABLE `contractor_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `type` enum('nib','siujk','sbu','npwp','akta_pendirian','ktp_direktur','sertifikat_k3','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `issued_at` date DEFAULT NULL,
  `expires_at` date DEFAULT NULL,
  `status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `contractor_documents_reviewed_by_foreign` (`reviewed_by`),
  KEY `contractor_documents_profile_type_idx` (`contractor_profile_id`,`type`),
  KEY `contractor_documents_status_idx` (`status`),
  KEY `contractor_documents_expiry_idx` (`expires_at`),
  CONSTRAINT `contractor_documents_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contractor_documents_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `contractor_profiles`
DROP TABLE IF EXISTS `contractor_profiles`;
CREATE TABLE `contractor_profiles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `company_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(170) COLLATE utf8mb4_unicode_ci NOT NULL,
  `business_entity` enum('PT','CV','UD','Koperasi','Perorangan') COLLATE utf8mb4_unicode_ci NOT NULL,
  `npwp` varchar(25) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nib` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Nomor Induk Berusaha (OSS RBA)',
  `business_qualification` enum('kecil','menengah','besar') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `established_year` smallint unsigned DEFAULT NULL,
  `employee_count` int unsigned DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `province_id` char(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `regency_id` char(4) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `district_id` char(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `logo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `website` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_name` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_account_number` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_account_holder` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_updated_at` timestamp NULL DEFAULT NULL,
  `legal_updated_at` timestamp NULL DEFAULT NULL,
  `verification_status` enum('unverified','pending','verified','rejected','suspended') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unverified',
  `verification_submitted_at` timestamp NULL DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `rating_avg` decimal(3,2) NOT NULL DEFAULT '0.00',
  `rating_count` int unsigned NOT NULL DEFAULT '0',
  `completed_projects_count` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contractor_profiles_user_id_unique` (`user_id`),
  UNIQUE KEY `contractor_profiles_slug_unique` (`slug`),
  KEY `contractor_profiles_verified_by_foreign` (`verified_by`),
  KEY `contractor_profiles_verification_idx` (`verification_status`),
  KEY `contractor_profiles_region_idx` (`province_id`,`regency_id`),
  KEY `contractor_profiles_rating_idx` (`rating_avg`),
  KEY `contractor_profiles_regency_id_foreign` (`regency_id`),
  KEY `contractor_profiles_district_id_foreign` (`district_id`),
  CONSTRAINT `contractor_profiles_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `contractor_profiles_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `contractor_profiles_regency_id_foreign` FOREIGN KEY (`regency_id`) REFERENCES `regencies` (`id`),
  CONSTRAINT `contractor_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contractor_profiles_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `contractor_service_areas`
DROP TABLE IF EXISTS `contractor_service_areas`;
CREATE TABLE `contractor_service_areas` (
  `contractor_profile_id` bigint unsigned NOT NULL,
  `regency_id` char(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`contractor_profile_id`,`regency_id`),
  KEY `contractor_service_areas_regency_idx` (`regency_id`),
  CONSTRAINT `contractor_service_areas_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contractor_service_areas_regency_id_foreign` FOREIGN KEY (`regency_id`) REFERENCES `regencies` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `contractor_specializations`
DROP TABLE IF EXISTS `contractor_specializations`;
CREATE TABLE `contractor_specializations` (
  `contractor_profile_id` bigint unsigned NOT NULL,
  `specialization_id` bigint unsigned NOT NULL,
  `years_experience` tinyint unsigned DEFAULT NULL,
  PRIMARY KEY (`contractor_profile_id`,`specialization_id`),
  KEY `contractor_specializations_spec_idx` (`specialization_id`),
  CONSTRAINT `contractor_specializations_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contractor_specializations_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `contracts`
DROP TABLE IF EXISTS `contracts`;
CREATE TABLE `contracts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contract_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `project_id` bigint unsigned NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `source` enum('tender','booking') COLLATE utf8mb4_unicode_ci NOT NULL,
  `bid_id` bigint unsigned DEFAULT NULL,
  `booking_id` bigint unsigned DEFAULT NULL,
  `payment_scheme_id` bigint unsigned DEFAULT NULL,
  `original_value` decimal(15,2) NOT NULL,
  `current_value` decimal(15,2) NOT NULL,
  `original_duration_days` smallint unsigned NOT NULL,
  `current_duration_days` smallint unsigned NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `retention_percent` decimal(5,2) NOT NULL DEFAULT '5.00',
  `retention_days` smallint unsigned NOT NULL DEFAULT '30',
  `platform_fee_percent` decimal(5,2) NOT NULL DEFAULT '0.00',
  `terms_and_conditions` longtext COLLATE utf8mb4_unicode_ci,
  `overall_progress` decimal(5,2) NOT NULL DEFAULT '0.00',
  `status` enum('draft','pending_signature','active','suspended','handover','retention','completed','terminated') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `client_signed_at` timestamp NULL DEFAULT NULL,
  `contractor_signed_at` timestamp NULL DEFAULT NULL,
  `activated_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `terminated_at` timestamp NULL DEFAULT NULL,
  `termination_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contracts_contract_number_unique` (`contract_number`),
  UNIQUE KEY `contracts_project_id_unique` (`project_id`),
  UNIQUE KEY `contracts_bid_id_unique` (`bid_id`),
  UNIQUE KEY `contracts_booking_id_unique` (`booking_id`),
  KEY `contracts_payment_scheme_id_foreign` (`payment_scheme_id`),
  KEY `contracts_status_idx` (`status`),
  KEY `contracts_client_status_idx` (`client_id`,`status`),
  KEY `contracts_contractor_status_idx` (`contractor_profile_id`,`status`),
  KEY `contracts_end_date_idx` (`end_date`),
  CONSTRAINT `contracts_bid_id_foreign` FOREIGN KEY (`bid_id`) REFERENCES `bids` (`id`),
  CONSTRAINT `contracts_booking_id_foreign` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`),
  CONSTRAINT `contracts_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`),
  CONSTRAINT `contracts_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`),
  CONSTRAINT `contracts_payment_scheme_id_foreign` FOREIGN KEY (`payment_scheme_id`) REFERENCES `payment_schemes` (`id`),
  CONSTRAINT `contracts_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `cost_estimations`
DROP TABLE IF EXISTS `cost_estimations`;
CREATE TABLE `cost_estimations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `specialization_id` bigint unsigned DEFAULT NULL,
  `province_id` char(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `building_area_m2` decimal(10,2) NOT NULL,
  `floors` tinyint unsigned NOT NULL DEFAULT '1',
  `material_class` enum('standard','medium','luxury') COLLATE utf8mb4_unicode_ci NOT NULL,
  `rate_per_m2` decimal(15,2) NOT NULL,
  `floor_factor` decimal(5,2) NOT NULL DEFAULT '1.00',
  `contingency_percent` decimal(5,2) NOT NULL DEFAULT '10.00',
  `estimated_total` decimal(15,2) NOT NULL,
  `breakdown` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cost_estimations_specialization_id_foreign` (`specialization_id`),
  KEY `cost_estimations_user_idx` (`user_id`),
  KEY `cost_estimations_province_id_foreign` (`province_id`),
  CONSTRAINT `cost_estimations_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `cost_estimations_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cost_estimations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `cost_rates`
DROP TABLE IF EXISTS `cost_rates`;
CREATE TABLE `cost_rates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `specialization_id` bigint unsigned DEFAULT NULL,
  `province_id` char(2) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'NULL = tarif nasional (default)',
  `material_class` enum('standard','medium','luxury') COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_per_m2` decimal(15,2) NOT NULL,
  `floor_multiplier` decimal(4,2) NOT NULL DEFAULT '1.10',
  `effective_from` date NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `cost_rates_lookup_idx` (`specialization_id`,`material_class`,`province_id`,`is_active`),
  KEY `cost_rates_province_id_foreign` (`province_id`),
  CONSTRAINT `cost_rates_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `cost_rates_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `disbursements`
DROP TABLE IF EXISTS `disbursements`;
CREATE TABLE `disbursements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `disbursement_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `milestone_id` bigint unsigned DEFAULT NULL,
  `retention_id` bigint unsigned DEFAULT NULL,
  `addendum_id` bigint unsigned DEFAULT NULL,
  `dispute_id` bigint unsigned DEFAULT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'milestone',
  `gross_amount` decimal(15,2) NOT NULL,
  `retention_deducted` decimal(15,2) NOT NULL DEFAULT '0.00',
  `platform_fee` decimal(15,2) NOT NULL DEFAULT '0.00',
  `net_amount` decimal(15,2) NOT NULL,
  `bank_name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bank_account_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bank_account_holder` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','processing','completed','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `processed_by` bigint unsigned DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `transfer_reference` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transfer_proof_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `disbursements_disbursement_number_unique` (`disbursement_number`),
  UNIQUE KEY `disbursements_milestone_type_unique` (`milestone_id`,`type`),
  UNIQUE KEY `disbursements_retention_type_unique` (`retention_id`,`type`),
  UNIQUE KEY `disbursements_addendum_type_unique` (`addendum_id`,`type`),
  UNIQUE KEY `disbursements_dispute_type_unique` (`dispute_id`,`type`),
  KEY `disbursements_processed_by_foreign` (`processed_by`),
  KEY `disbursements_status_idx` (`status`),
  KEY `disbursements_contractor_idx` (`contractor_profile_id`,`status`),
  KEY `disbursements_contract_idx` (`contract_id`),
  CONSTRAINT `disbursements_addendum_id_foreign` FOREIGN KEY (`addendum_id`) REFERENCES `addenda` (`id`) ON DELETE SET NULL,
  CONSTRAINT `disbursements_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `disbursements_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`),
  CONSTRAINT `disbursements_dispute_id_foreign` FOREIGN KEY (`dispute_id`) REFERENCES `disputes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `disbursements_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`),
  CONSTRAINT `disbursements_processed_by_foreign` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `disbursements_retention_id_foreign` FOREIGN KEY (`retention_id`) REFERENCES `retentions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `dispute_messages`
DROP TABLE IF EXISTS `dispute_messages`;
CREATE TABLE `dispute_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `dispute_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_id` bigint unsigned DEFAULT NULL,
  `is_internal_note` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `dispute_messages_user_id_foreign` (`user_id`),
  KEY `dispute_messages_document_id_foreign` (`document_id`),
  KEY `dispute_messages_dispute_idx` (`dispute_id`,`created_at`),
  CONSTRAINT `dispute_messages_dispute_id_foreign` FOREIGN KEY (`dispute_id`) REFERENCES `disputes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `dispute_messages_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `dispute_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `disputes`
DROP TABLE IF EXISTS `disputes`;
CREATE TABLE `disputes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ticket_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `milestone_id` bigint unsigned DEFAULT NULL,
  `raised_by` bigint unsigned NOT NULL,
  `category` enum('progress_quality','payment','delay','addendum','retention_claim','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `priority` enum('low','medium','high') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `status` enum('open','under_review','awaiting_response','resolved','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `assigned_admin_id` bigint unsigned DEFAULT NULL,
  `resolution` enum('release_to_contractor','refund_to_client','partial_split','rework_required','no_action') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contractor_share_percent` decimal(5,2) DEFAULT NULL,
  `resolution_notes` text COLLATE utf8mb4_unicode_ci,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `disputes_ticket_number_unique` (`ticket_number`),
  KEY `disputes_milestone_id_foreign` (`milestone_id`),
  KEY `disputes_raised_by_foreign` (`raised_by`),
  KEY `disputes_status_priority_idx` (`status`,`priority`),
  KEY `disputes_contract_idx` (`contract_id`),
  KEY `disputes_admin_idx` (`assigned_admin_id`,`status`),
  CONSTRAINT `disputes_assigned_admin_id_foreign` FOREIGN KEY (`assigned_admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `disputes_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `disputes_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`),
  CONSTRAINT `disputes_raised_by_foreign` FOREIGN KEY (`raised_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `districts`
DROP TABLE IF EXISTS `districts`;
CREATE TABLE `districts` (
  `id` char(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Kode kecamatan, mis. 3273010',
  `regency_id` char(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `districts_regency_idx` (`regency_id`),
  CONSTRAINT `districts_regency_id_foreign` FOREIGN KEY (`regency_id`) REFERENCES `regencies` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `documents`
DROP TABLE IF EXISTS `documents`;
CREATE TABLE `documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned DEFAULT NULL,
  `documentable_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `documentable_id` bigint unsigned NOT NULL,
  `category` enum('floor_plan','site_photo','reference','rab','quotation','spk','invoice','receipt','progress_photo','addendum','bast','dispute_evidence','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `disk` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local',
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `size_bytes` bigint unsigned DEFAULT NULL,
  `checksum_sha256` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `version` smallint unsigned NOT NULL DEFAULT '1',
  `is_final` tinyint(1) NOT NULL DEFAULT '0',
  `is_system_generated` tinyint(1) NOT NULL DEFAULT '0',
  `visibility` enum('private','project_members','public') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'project_members',
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `documents_project_category_idx` (`project_id`,`category`),
  KEY `documents_documentable_idx` (`documentable_type`,`documentable_id`),
  CONSTRAINT `documents_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `escrow_transactions`
DROP TABLE IF EXISTS `escrow_transactions`;
CREATE TABLE `escrow_transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `transaction_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `milestone_id` bigint unsigned DEFAULT NULL,
  `invoice_id` bigint unsigned DEFAULT NULL,
  `payment_id` bigint unsigned DEFAULT NULL,
  `disbursement_id` bigint unsigned DEFAULT NULL,
  `retention_id` bigint unsigned DEFAULT NULL,
  `dispute_id` bigint unsigned DEFAULT NULL,
  `type` enum('deposit','release','retention_hold','retention_release','refund','platform_fee','adjustment') COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` enum('credit','debit') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `balance_after` decimal(15,2) NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `escrow_transactions_transaction_code_unique` (`transaction_code`),
  UNIQUE KEY `escrow_tx_invoice_type_unique` (`invoice_id`,`type`),
  UNIQUE KEY `escrow_tx_disbursement_type_unique` (`disbursement_id`,`type`),
  KEY `escrow_transactions_milestone_id_foreign` (`milestone_id`),
  KEY `escrow_transactions_payment_id_foreign` (`payment_id`),
  KEY `escrow_transactions_retention_id_foreign` (`retention_id`),
  KEY `escrow_transactions_dispute_id_foreign` (`dispute_id`),
  KEY `escrow_transactions_created_by_foreign` (`created_by`),
  KEY `escrow_transactions_contract_idx` (`contract_id`,`created_at`),
  KEY `escrow_transactions_type_idx` (`type`),
  CONSTRAINT `escrow_transactions_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `escrow_transactions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `escrow_transactions_disbursement_id_foreign` FOREIGN KEY (`disbursement_id`) REFERENCES `disbursements` (`id`),
  CONSTRAINT `escrow_transactions_dispute_id_foreign` FOREIGN KEY (`dispute_id`) REFERENCES `disputes` (`id`),
  CONSTRAINT `escrow_transactions_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `escrow_transactions_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`),
  CONSTRAINT `escrow_transactions_payment_id_foreign` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  CONSTRAINT `escrow_transactions_retention_id_foreign` FOREIGN KEY (`retention_id`) REFERENCES `retentions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `handovers`
DROP TABLE IF EXISTS `handovers`;
CREATE TABLE `handovers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `bast_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `type` enum('pho','fho') COLLATE utf8mb4_unicode_ci NOT NULL,
  `inspection_date` date DEFAULT NULL,
  `defect_notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','pending_signature','signed','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `client_signed_at` timestamp NULL DEFAULT NULL,
  `contractor_signed_at` timestamp NULL DEFAULT NULL,
  `signed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `handovers_contract_type_unique` (`contract_id`,`type`),
  UNIQUE KEY `handovers_bast_number_unique` (`bast_number`),
  CONSTRAINT `handovers_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `invoices`
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contract_id` bigint unsigned NOT NULL,
  `milestone_id` bigint unsigned DEFAULT NULL,
  `addendum_id` bigint unsigned DEFAULT NULL,
  `type` enum('milestone','addendum') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'milestone',
  `amount` decimal(15,2) NOT NULL,
  `admin_fee` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(15,2) NOT NULL,
  `status` enum('unpaid','paid','overdue','cancelled','void') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `issued_at` timestamp NULL DEFAULT NULL,
  `due_date` date NOT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `reminder_sent_at` timestamp NULL DEFAULT NULL,
  `overdue_notified_at` timestamp NULL DEFAULT NULL,
  `void_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_invoice_number_unique` (`invoice_number`),
  KEY `invoices_addendum_id_foreign` (`addendum_id`),
  KEY `invoices_status_due_idx` (`status`,`due_date`),
  KEY `invoices_contract_idx` (`contract_id`),
  KEY `invoices_milestone_status_idx` (`milestone_id`,`status`),
  CONSTRAINT `invoices_addendum_id_foreign` FOREIGN KEY (`addendum_id`) REFERENCES `addenda` (`id`),
  CONSTRAINT `invoices_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `invoices_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `milestones`
DROP TABLE IF EXISTS `milestones`;
CREATE TABLE `milestones` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` bigint unsigned NOT NULL,
  `sequence` tinyint unsigned NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('down_payment','progress','handover') COLLATE utf8mb4_unicode_ci NOT NULL,
  `percentage` decimal(5,2) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `progress_target_percent` decimal(5,2) NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('locked','awaiting_payment','funded','under_review','approved','disbursed','disputed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'locked',
  `invoiced_at` timestamp NULL DEFAULT NULL,
  `funded_at` timestamp NULL DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `disbursed_at` timestamp NULL DEFAULT NULL,
  `revision_count` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `milestones_contract_seq_unique` (`contract_id`,`sequence`),
  KEY `milestones_approved_by_foreign` (`approved_by`),
  KEY `milestones_status_due_idx` (`status`,`due_date`),
  CONSTRAINT `milestones_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `milestones_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `notification_logs`
DROP TABLE IF EXISTS `notification_logs`;
CREATE TABLE `notification_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `channel` enum('email','whatsapp') COLLATE utf8mb4_unicode_ci NOT NULL,
  `provider` enum('brevo','resend','fonnte','log') COLLATE utf8mb4_unicode_ci NOT NULL,
  `event` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `status` enum('queued','sent','delivered','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `provider_message_id` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `related_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `related_id` bigint unsigned DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notification_logs_status_channel_idx` (`status`,`channel`),
  KEY `notification_logs_event_idx` (`event`),
  KEY `notification_logs_related_idx` (`related_type`,`related_id`),
  KEY `notification_logs_user_idx` (`user_id`),
  CONSTRAINT `notification_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `notifications`
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_id` bigint unsigned NOT NULL,
  `data` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_idx` (`notifiable_type`,`notifiable_id`,`read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `password_reset_tokens`
DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `payment_scheme_items`
DROP TABLE IF EXISTS `payment_scheme_items`;
CREATE TABLE `payment_scheme_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_scheme_id` bigint unsigned NOT NULL,
  `sequence` tinyint unsigned NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('down_payment','progress','handover') COLLATE utf8mb4_unicode_ci NOT NULL,
  `percentage` decimal(5,2) NOT NULL,
  `progress_target_percent` decimal(5,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_scheme_items_seq_unique` (`payment_scheme_id`,`sequence`),
  CONSTRAINT `payment_scheme_items_payment_scheme_id_foreign` FOREIGN KEY (`payment_scheme_id`) REFERENCES `payment_schemes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `payment_schemes`
DROP TABLE IF EXISTS `payment_schemes`;
CREATE TABLE `payment_schemes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `retention_percent` decimal(5,2) NOT NULL DEFAULT '5.00',
  `retention_days` smallint unsigned NOT NULL DEFAULT '30',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `payment_webhook_logs`
DROP TABLE IF EXISTS `payment_webhook_logs`;
CREATE TABLE `payment_webhook_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_code` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gross_amount` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signature_key` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_signature_valid` tinyint(1) NOT NULL DEFAULT '0',
  `payload` json NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `processing_result` enum('processed','ignored_duplicate','invalid_signature','not_found','error') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `processed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payment_webhook_logs_order_idx` (`order_id`),
  KEY `payment_webhook_logs_created_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `payments`
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint unsigned NOT NULL,
  `order_id` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `gateway` enum('midtrans','manual') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'midtrans',
  `snap_token` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snap_redirect_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gross_amount` decimal(15,2) NOT NULL,
  `payment_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `va_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_status` enum('pending','capture','settlement','deny','cancel','expire','failure','refund','partial_refund') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `fraud_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transaction_time` datetime DEFAULT NULL,
  `settlement_time` datetime DEFAULT NULL,
  `expiry_time` datetime DEFAULT NULL,
  `raw_notification` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_order_id_unique` (`order_id`),
  UNIQUE KEY `payments_transaction_id_unique` (`transaction_id`),
  KEY `payments_invoice_status_idx` (`invoice_id`,`transaction_status`),
  CONSTRAINT `payments_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `portfolio_images`
DROP TABLE IF EXISTS `portfolio_images`;
CREATE TABLE `portfolio_images` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `portfolio_id` bigint unsigned NOT NULL,
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `caption` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` smallint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `portfolio_images_portfolio_idx` (`portfolio_id`,`sort_order`),
  CONSTRAINT `portfolio_images_portfolio_id_foreign` FOREIGN KEY (`portfolio_id`) REFERENCES `portfolios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `portfolios`
DROP TABLE IF EXISTS `portfolios`;
CREATE TABLE `portfolios` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `specialization_id` bigint unsigned DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year` smallint unsigned DEFAULT NULL,
  `project_value` decimal(15,2) DEFAULT NULL,
  `cover_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `portfolios_specialization_id_foreign` (`specialization_id`),
  KEY `portfolios_profile_idx` (`contractor_profile_id`),
  CONSTRAINT `portfolios_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `portfolios_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `progress_reports`
DROP TABLE IF EXISTS `progress_reports`;
CREATE TABLE `progress_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` bigint unsigned NOT NULL,
  `milestone_id` bigint unsigned DEFAULT NULL,
  `reported_by` bigint unsigned NOT NULL,
  `report_date` date NOT NULL,
  `progress_percent` decimal(5,2) NOT NULL,
  `previous_percent` decimal(5,2) NOT NULL DEFAULT '0.00',
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `workers_count` smallint unsigned DEFAULT NULL,
  `weather` enum('sunny','cloudy','rainy','storm') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `issues` text COLLATE utf8mb4_unicode_ci,
  `is_milestone_claim` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('submitted','approved','revision_requested','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'submitted',
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `progress_reports_reported_by_foreign` (`reported_by`),
  KEY `progress_reports_reviewed_by_foreign` (`reviewed_by`),
  KEY `progress_reports_contract_date_idx` (`contract_id`,`report_date`),
  KEY `progress_reports_milestone_status_idx` (`milestone_id`,`status`),
  CONSTRAINT `progress_reports_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `progress_reports_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `milestones` (`id`) ON DELETE SET NULL,
  CONSTRAINT `progress_reports_reported_by_foreign` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`),
  CONSTRAINT `progress_reports_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `project_messages`
DROP TABLE IF EXISTS `project_messages`;
CREATE TABLE `project_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint unsigned NOT NULL,
  `sender_id` bigint unsigned NOT NULL,
  `body` text COLLATE utf8mb4_unicode_ci,
  `document_id` bigint unsigned DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `project_messages_sender_id_foreign` (`sender_id`),
  KEY `project_messages_document_id_foreign` (`document_id`),
  KEY `project_messages_project_created_idx` (`project_id`,`created_at`),
  KEY `project_messages_unread_idx` (`project_id`,`read_at`),
  CONSTRAINT `project_messages_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `project_messages_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_messages_sender_id_foreign` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `projects`
DROP TABLE IF EXISTS `projects`;
CREATE TABLE `projects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `specialization_id` bigint unsigned DEFAULT NULL,
  `cost_estimation_id` bigint unsigned DEFAULT NULL,
  `procurement_method` enum('open_tender','direct_booking') COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(220) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `building_type` enum('rumah_tinggal','ruko','gedung_kantor','gudang','fasilitas_umum','infrastruktur','interior','lainnya') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'rumah_tinggal',
  `work_type` enum('new_build','renovation','extension','repair') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new_build',
  `land_area_m2` decimal(10,2) DEFAULT NULL,
  `building_area_m2` decimal(10,2) DEFAULT NULL,
  `floors` tinyint unsigned DEFAULT NULL,
  `material_class` enum('standard','medium','luxury') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `budget_ceiling` decimal(15,2) NOT NULL COMMENT 'Pagu anggaran (HPS klien)',
  `expected_start_date` date DEFAULT NULL,
  `expected_duration_days` smallint unsigned DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `province_id` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `regency_id` char(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `district_id` char(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `status` enum('draft','procurement','contracted','ongoing','handover','retention','closed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancel_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `projects_code_unique` (`code`),
  UNIQUE KEY `projects_slug_unique` (`slug`),
  KEY `projects_cost_estimation_id_foreign` (`cost_estimation_id`),
  KEY `projects_client_status_idx` (`client_id`,`status`),
  KEY `projects_method_status_idx` (`procurement_method`,`status`),
  KEY `projects_region_idx` (`province_id`,`regency_id`),
  KEY `projects_spec_idx` (`specialization_id`),
  KEY `projects_geo_idx` (`latitude`,`longitude`),
  KEY `projects_regency_id_foreign` (`regency_id`),
  KEY `projects_district_id_foreign` (`district_id`),
  CONSTRAINT `projects_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`),
  CONSTRAINT `projects_cost_estimation_id_foreign` FOREIGN KEY (`cost_estimation_id`) REFERENCES `cost_estimations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_district_id_foreign` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `projects_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  CONSTRAINT `projects_regency_id_foreign` FOREIGN KEY (`regency_id`) REFERENCES `regencies` (`id`),
  CONSTRAINT `projects_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `provinces`
DROP TABLE IF EXISTS `provinces`;
CREATE TABLE `provinces` (
  `id` char(2) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Kode BPS provinsi, mis. 32',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `regencies`
DROP TABLE IF EXISTS `regencies`;
CREATE TABLE `regencies` (
  `id` char(4) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Kode kab/kota, mis. 3273',
  `province_id` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `regencies_province_idx` (`province_id`),
  CONSTRAINT `regencies_province_id_foreign` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `retentions`
DROP TABLE IF EXISTS `retentions`;
CREATE TABLE `retentions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` bigint unsigned NOT NULL,
  `handover_id` bigint unsigned DEFAULT NULL,
  `percent` decimal(5,2) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `held_at` timestamp NULL DEFAULT NULL,
  `release_due_at` timestamp NULL DEFAULT NULL,
  `status` enum('held','claimed','released','forfeited') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'held',
  `claim_notes` text COLLATE utf8mb4_unicode_ci,
  `released_at` timestamp NULL DEFAULT NULL,
  `released_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `retentions_contract_id_unique` (`contract_id`),
  KEY `retentions_handover_id_foreign` (`handover_id`),
  KEY `retentions_released_by_foreign` (`released_by`),
  KEY `retentions_status_due_idx` (`status`,`release_due_at`),
  CONSTRAINT `retentions_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `retentions_handover_id_foreign` FOREIGN KEY (`handover_id`) REFERENCES `handovers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `retentions_released_by_foreign` FOREIGN KEY (`released_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `reviews`
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contract_id` bigint unsigned NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `rating` tinyint unsigned NOT NULL,
  `quality_rating` tinyint unsigned DEFAULT NULL,
  `timeliness_rating` tinyint unsigned DEFAULT NULL,
  `communication_rating` tinyint unsigned DEFAULT NULL,
  `comment` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reviews_contract_id_unique` (`contract_id`),
  KEY `reviews_client_id_foreign` (`client_id`),
  KEY `reviews_contractor_idx` (`contractor_profile_id`),
  CONSTRAINT `reviews_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `users` (`id`),
  CONSTRAINT `reviews_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`),
  CONSTRAINT `reviews_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `service_catalogs`
DROP TABLE IF EXISTS `service_catalogs`;
CREATE TABLE `service_catalogs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `contractor_profile_id` bigint unsigned NOT NULL,
  `specialization_id` bigint unsigned DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `unit` enum('m2','m3','unit','titik','paket') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'm2',
  `price_min` decimal(15,2) NOT NULL,
  `price_max` decimal(15,2) DEFAULT NULL,
  `estimated_duration_days` smallint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `service_catalogs_profile_active_idx` (`contractor_profile_id`,`is_active`),
  KEY `service_catalogs_spec_idx` (`specialization_id`),
  CONSTRAINT `service_catalogs_contractor_profile_id_foreign` FOREIGN KEY (`contractor_profile_id`) REFERENCES `contractor_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `service_catalogs_specialization_id_foreign` FOREIGN KEY (`specialization_id`) REFERENCES `specializations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `settings`
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci,
  `type` enum('string','integer','decimal','boolean','json') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'string',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `settings_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `site_visits`
DROP TABLE IF EXISTS `site_visits`;
CREATE TABLE `site_visits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` bigint unsigned NOT NULL,
  `proposed_by` bigint unsigned NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `duration_minutes` smallint unsigned NOT NULL DEFAULT '60',
  `status` enum('proposed','confirmed','rescheduled','completed','cancelled','no_show') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'proposed',
  `location_notes` text COLLATE utf8mb4_unicode_ci,
  `result_notes` text COLLATE utf8mb4_unicode_ci,
  `measured_area_m2` decimal(10,2) DEFAULT NULL,
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `site_visits_proposed_by_foreign` (`proposed_by`),
  KEY `site_visits_booking_status_idx` (`booking_id`,`status`),
  KEY `site_visits_schedule_idx` (`scheduled_at`),
  CONSTRAINT `site_visits_booking_id_foreign` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `site_visits_proposed_by_foreign` FOREIGN KEY (`proposed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `specializations`
DROP TABLE IF EXISTS `specializations`;
CREATE TABLE `specializations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `specializations_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `tender_questions`
DROP TABLE IF EXISTS `tender_questions`;
CREATE TABLE `tender_questions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tender_id` bigint unsigned NOT NULL,
  `asked_by` bigint unsigned NOT NULL,
  `question` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `answer` text COLLATE utf8mb4_unicode_ci,
  `answered_by` bigint unsigned DEFAULT NULL,
  `answered_at` timestamp NULL DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tender_questions_asked_by_foreign` (`asked_by`),
  KEY `tender_questions_answered_by_foreign` (`answered_by`),
  KEY `tender_questions_tender_idx` (`tender_id`,`created_at`),
  CONSTRAINT `tender_questions_answered_by_foreign` FOREIGN KEY (`answered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tender_questions_asked_by_foreign` FOREIGN KEY (`asked_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tender_questions_tender_id_foreign` FOREIGN KEY (`tender_id`) REFERENCES `tenders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `tenders`
DROP TABLE IF EXISTS `tenders`;
CREATE TABLE `tenders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tender_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `project_id` bigint unsigned NOT NULL,
  `status` enum('draft','published','evaluation','awarded','failed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `requirements` text COLLATE utf8mb4_unicode_ci,
  `min_contractor_rating` decimal(3,2) DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `aanwijzing_deadline` datetime DEFAULT NULL,
  `bid_deadline` datetime DEFAULT NULL,
  `evaluation_deadline` datetime DEFAULT NULL,
  `awarded_bid_id` bigint unsigned DEFAULT NULL,
  `awarded_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `cancel_reason` text COLLATE utf8mb4_unicode_ci,
  `bids_count` int unsigned NOT NULL DEFAULT '0',
  `questions_count` int unsigned NOT NULL DEFAULT '0',
  `view_count` int unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenders_tender_number_unique` (`tender_number`),
  UNIQUE KEY `tenders_project_id_unique` (`project_id`),
  UNIQUE KEY `tenders_awarded_bid_id_unique` (`awarded_bid_id`),
  KEY `tenders_status_deadline_idx` (`status`,`bid_deadline`),
  KEY `tenders_published_idx` (`published_at`),
  CONSTRAINT `tenders_awarded_bid_fk` FOREIGN KEY (`awarded_bid_id`) REFERENCES `bids` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tenders_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `user_login_devices`
DROP TABLE IF EXISTS `user_login_devices`;
CREATE TABLE `user_login_devices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `session_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `session_token` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_fingerprint` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'desktop',
  `device_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `os_name` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `os_version` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `browser_name` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `browser_version` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `viewport_size` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `orientation` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_trusted` tinyint(1) NOT NULL DEFAULT '1',
  `logged_in_at` timestamp NULL DEFAULT NULL,
  `last_active_at` timestamp NULL DEFAULT NULL,
  `logged_out_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_devices_active_idx` (`user_id`,`logged_out_at`,`last_active_at`),
  KEY `user_login_devices_session_id_index` (`session_id`),
  KEY `user_login_devices_session_token_index` (`session_token`),
  KEY `user_login_devices_device_fingerprint_index` (`device_fingerprint`),
  CONSTRAINT `user_login_devices_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: `users`
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `google_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'No. WhatsApp format 62xxxxxxxx (Fonnte)',
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('client','contractor','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'client',
  `avatar_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `banned_at` timestamp NULL DEFAULT NULL,
  `banned_by` bigint unsigned DEFAULT NULL,
  `ban_reason` text COLLATE utf8mb4_unicode_ci,
  `wa_notification_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `email_notification_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_phone_unique` (`phone`),
  UNIQUE KEY `users_google_id_unique` (`google_id`),
  KEY `users_role_active_idx` (`role`,`is_active`),
  KEY `users_banned_by_foreign` (`banned_by`),
  CONSTRAINT `users_banned_by_foreign` FOREIGN KEY (`banned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Composite Performance Indexes (Pre-Publish Hardening)
ALTER TABLE `escrow_transactions` ADD INDEX `idx_escrow_contract_id_bal` (`contract_id`, `id`, `balance_after`);
ALTER TABLE `payments` ADD INDEX `idx_payments_inv_gw_st` (`invoice_id`, `gateway`, `transaction_status`, `id`);
ALTER TABLE `disputes` ADD INDEX `idx_disputes_contract_status` (`contract_id`, `status`);
ALTER TABLE `user_login_devices` ADD INDEX `idx_devices_user_tok_out` (`user_id`, `session_token`, `logged_out_at`);
ALTER TABLE `invoices` ADD INDEX `idx_invoices_contract_status` (`contract_id`, `status`);
ALTER TABLE `invoices` ADD INDEX `idx_invoices_addendum_status` (`addendum_id`, `status`);
ALTER TABLE `milestones` ADD INDEX `idx_milestones_contract_status_seq` (`contract_id`, `status`, `sequence`);
ALTER TABLE `notifications` ADD INDEX `idx_notif_notifiable_created` (`notifiable_type`, `notifiable_id`, `created_at`);
ALTER TABLE `cost_rates` ADD INDEX `idx_cost_rates_mat_act_eff` (`material_class`, `is_active`, `effective_from`);

SET FOREIGN_KEY_CHECKS = 1;
