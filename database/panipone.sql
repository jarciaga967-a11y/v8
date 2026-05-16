-- PanipOne Barangay Information System
-- Database Schema & Seed Data
-- For use with XAMPP / phpMyAdmin (MySQL / MariaDB)

CREATE DATABASE IF NOT EXISTS `panipone`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `panipone`;

-- Drop in reverse dependency order
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `ratings_reviews`;
DROP TABLE IF EXISTS `directory_reviews`;
DROP TABLE IF EXISTS `messages`;
-- (directory_reviews recreated below for legacy view_user.php compatibility)
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `appointments`;
DROP TABLE IF EXISTS `hearing_schedule`;
DROP TABLE IF EXISTS `mediation_schedule`;
DROP TABLE IF EXISTS `complaint_evidence`;
DROP TABLE IF EXISTS `blotter_records`;
DROP TABLE IF EXISTS `complaints`;
DROP TABLE IF EXISTS `files`;
DROP TABLE IF EXISTS `incident_reports`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `document_requests`;
DROP TABLE IF EXISTS `business_listings`;
DROP TABLE IF EXISTS `directory_posts`;
DROP TABLE IF EXISTS `households`;
DROP TABLE IF EXISTS `residents`;
DROP TABLE IF EXISTS `users`;

-- -----------------------------------------------------
-- Table: users
-- -----------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) DEFAULT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `first_name` VARCHAR(80) NOT NULL DEFAULT '',
  `middle_name` VARCHAR(80) DEFAULT NULL,
  `last_name` VARCHAR(80) NOT NULL DEFAULT '',
  `suffix` VARCHAR(20) DEFAULT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL UNIQUE,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `province` VARCHAR(80) DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `barangay` VARCHAR(80) DEFAULT NULL,
  `purok` VARCHAR(40) DEFAULT NULL,
  `bio` TEXT DEFAULT NULL,
  `birthdate` DATE DEFAULT NULL,
  `gender` ENUM('male','female','other') DEFAULT NULL,
  `civil_status` ENUM('single','married','widowed','separated','divorced') DEFAULT NULL,
  `is_senior` TINYINT(1) NOT NULL DEFAULT 0,
  `is_pwd` TINYINT(1) NOT NULL DEFAULT 0,
  `is_solo_parent` TINYINT(1) NOT NULL DEFAULT 0,
  `household_id` INT UNSIGNED DEFAULT NULL,
  `role` ENUM('admin','secretary','kagawad','captain','tanod','resident') NOT NULL DEFAULT 'resident',
  `profile_image` VARCHAR(255) DEFAULT NULL,
  -- Sequential approval workflow for resident registration
  `account_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'pending',
  `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  `secretary_approved_at` TIMESTAMP NULL DEFAULT NULL,
  `kagawad_approved_at`   TIMESTAMP NULL DEFAULT NULL,
  `captain_approved_at`   TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT DEFAULT NULL,
  `status` ENUM('active','suspended') NOT NULL DEFAULT 'active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_role` (`role`),
  KEY `idx_account_status` (`account_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: households (basic family tracking)
-- -----------------------------------------------------
CREATE TABLE `households` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `household_code` VARCHAR(40) NOT NULL UNIQUE,
  `head_user_id` INT UNSIGNED DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `purok` VARCHAR(40) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_hh_head` FOREIGN KEY (`head_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: directory_posts (skills / services)
-- -----------------------------------------------------
CREATE TABLE `directory_posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `post_type` ENUM('skill','service','other') NOT NULL DEFAULT 'skill',
  `category` VARCHAR(80) DEFAULT NULL,
  `custom_category` VARCHAR(120) DEFAULT NULL,
  `title` VARCHAR(150) NOT NULL,
  `content` TEXT NOT NULL,
  `skills` VARCHAR(255) DEFAULT NULL,
  `contact_email` VARCHAR(150) DEFAULT NULL,
  `contact_phone` VARCHAR(30) DEFAULT NULL,
  `contact_info` VARCHAR(255) DEFAULT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `approval_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'pending',
  `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  `rejection_reason` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_dp_user` (`user_id`),
  KEY `idx_dp_status` (`approval_status`),
  CONSTRAINT `fk_dp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: business_listings
-- -----------------------------------------------------
CREATE TABLE `business_listings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `business_name` VARCHAR(180) NOT NULL,
  `permit_no` VARCHAR(60) DEFAULT NULL,
  `category` VARCHAR(80) DEFAULT NULL,
  `description` TEXT NOT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `contact` VARCHAR(80) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `hours` VARCHAR(120) DEFAULT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `permit_status` ENUM('not_filed','filed','renewed','expired') NOT NULL DEFAULT 'not_filed',
  `permit_issued_at` DATE DEFAULT NULL,
  `permit_expires_at` DATE DEFAULT NULL,
  `next_inspection_at` DATETIME DEFAULT NULL,
  `approval_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'pending',
  `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  `rejection_reason` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_bl_user` (`user_id`),
  KEY `idx_bl_status` (`approval_status`),
  CONSTRAINT `fk_bl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: document_requests (with QR + pickup details)
-- -----------------------------------------------------
CREATE TABLE `document_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `document_type` VARCHAR(80) NOT NULL,
  `purpose` TEXT NOT NULL,
  `valid_id_path` VARCHAR(255) DEFAULT NULL,
  `tracking_code` VARCHAR(40) DEFAULT NULL UNIQUE,
  `status` ENUM('pending','approved','ready_for_pickup','claimed','declined') NOT NULL DEFAULT 'pending',
  `pickup_date` DATE DEFAULT NULL,
  `pickup_time` TIME DEFAULT NULL,
  `pickup_items` TEXT DEFAULT NULL,
  `remarks` TEXT DEFAULT NULL,
  `processed_by` INT UNSIGNED DEFAULT NULL,
  `processed_at` TIMESTAMP NULL DEFAULT NULL,
  `claimed_at` TIMESTAMP NULL DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_dr_user` (`user_id`),
  KEY `fk_dr_processor` (`processed_by`),
  CONSTRAINT `fk_dr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dr_processor` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: announcements
-- -----------------------------------------------------
CREATE TABLE `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `content` TEXT NOT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `priority` ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
  `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ann_user` (`user_id`),
  CONSTRAINT `fk_ann_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: incident_reports (Tanod reports)
-- -----------------------------------------------------
CREATE TABLE `incident_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanod_id` INT UNSIGNED NOT NULL,
  `incident_type` VARCHAR(120) NOT NULL,
  `location` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `incident_date` DATETIME NOT NULL,
  `status` ENUM('new','reviewed','resolved') NOT NULL DEFAULT 'new',
  `reviewed_by` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ir_tanod` (`tanod_id`),
  KEY `fk_ir_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_ir_tanod` FOREIGN KEY (`tanod_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ir_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: files (generic uploads registry)
-- -----------------------------------------------------
CREATE TABLE `files` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `path` VARCHAR(255) NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(120) DEFAULT NULL,
  `size_bytes` INT UNSIGNED DEFAULT NULL,
  `related_table` VARCHAR(60) DEFAULT NULL,
  `related_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_files_user` (`user_id`),
  CONSTRAINT `fk_files_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: complaints
-- -----------------------------------------------------
CREATE TABLE `complaints` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `case_no` VARCHAR(40) DEFAULT NULL UNIQUE,
  `title` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `respondent_name` VARCHAR(180) NOT NULL,
  `incident_date` DATETIME NOT NULL,
  `incident_location` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `witness_name` VARCHAR(180) DEFAULT NULL,
  `witness_contact` VARCHAR(80) DEFAULT NULL,
  `status` ENUM(
      'pending_review','under_investigation','scheduled_mediation',
      'scheduled_hearing','resolved','dismissed','escalated'
    ) NOT NULL DEFAULT 'pending_review',
  `handled_by` INT UNSIGNED DEFAULT NULL,
  `resolution` TEXT DEFAULT NULL,
  `resolved_at` TIMESTAMP NULL DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_cmp_user` (`user_id`),
  KEY `fk_cmp_handler` (`handled_by`),
  KEY `idx_cmp_status` (`status`),
  CONSTRAINT `fk_cmp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cmp_handler` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: complaint_evidence
-- -----------------------------------------------------
CREATE TABLE `complaint_evidence` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `original_name` VARCHAR(255) DEFAULT NULL,
  `mime_type` VARCHAR(80) DEFAULT NULL,
  `size_bytes` INT UNSIGNED DEFAULT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ce_complaint` (`complaint_id`),
  KEY `fk_ce_user` (`uploaded_by`),
  CONSTRAINT `fk_ce_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ce_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: blotter_records
-- -----------------------------------------------------
CREATE TABLE `blotter_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED DEFAULT NULL,
  `blotter_no` VARCHAR(40) NOT NULL UNIQUE,
  `entry_date` DATETIME NOT NULL,
  `complainant` VARCHAR(180) NOT NULL,
  `respondent`  VARCHAR(180) NOT NULL,
  `nature` VARCHAR(120) NOT NULL,
  `narrative` TEXT NOT NULL,
  `action_taken` TEXT DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('open','in_progress','resolved','dismissed') NOT NULL DEFAULT 'open',
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_blt_complaint` (`complaint_id`),
  KEY `fk_blt_recorder` (`recorded_by`),
  CONSTRAINT `fk_blt_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_blt_recorder`  FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: mediation_schedule
-- -----------------------------------------------------
CREATE TABLE `mediation_schedule` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED NOT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `location` VARCHAR(180) DEFAULT NULL,
  `mediator_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('scheduled','done','rescheduled','cancelled') NOT NULL DEFAULT 'scheduled',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ms_complaint` (`complaint_id`),
  KEY `fk_ms_mediator` (`mediator_id`),
  CONSTRAINT `fk_ms_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ms_mediator`  FOREIGN KEY (`mediator_id`)  REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: hearing_schedule
-- -----------------------------------------------------
CREATE TABLE `hearing_schedule` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED NOT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `location` VARCHAR(180) DEFAULT NULL,
  `presiding_officer_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('scheduled','done','rescheduled','cancelled') NOT NULL DEFAULT 'scheduled',
  `decision` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_hs_complaint` (`complaint_id`),
  KEY `fk_hs_officer` (`presiding_officer_id`),
  CONSTRAINT `fk_hs_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hs_officer`   FOREIGN KEY (`presiding_officer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: appointments
-- -----------------------------------------------------
CREATE TABLE `appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `service` VARCHAR(120) NOT NULL,
  `purpose` TEXT DEFAULT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `status` ENUM('pending','approved','rejected','completed','cancelled','no_show') NOT NULL DEFAULT 'pending',
  `queue_no` VARCHAR(20) DEFAULT NULL,
  `processed_by` INT UNSIGNED DEFAULT NULL,
  `processed_at` TIMESTAMP NULL DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_appt_user` (`user_id`),
  KEY `fk_appt_processor` (`processed_by`),
  KEY `idx_appt_status` (`status`),
  CONSTRAINT `fk_appt_user`      FOREIGN KEY (`user_id`)      REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_processor` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: notifications
-- -----------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `channel` ENUM('in_system','email','sms') NOT NULL DEFAULT 'in_system',
  `message` VARCHAR(255) NOT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_notif_user` (`user_id`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: messages (direct messaging)
-- -----------------------------------------------------
CREATE TABLE `messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender_id` INT UNSIGNED NOT NULL,
  `recipient_id` INT UNSIGNED NOT NULL,
  `subject` VARCHAR(180) DEFAULT NULL,
  `body` TEXT NOT NULL,
  `related_type` ENUM('directory','business','general','complaint','appointment') NOT NULL DEFAULT 'general',
  `related_id` INT UNSIGNED DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `parent_id` INT UNSIGNED DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_msg_sender` (`sender_id`),
  KEY `fk_msg_recipient` (`recipient_id`),
  KEY `fk_msg_parent` (`parent_id`),
  CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_parent` FOREIGN KEY (`parent_id`) REFERENCES `messages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: directory_reviews (kept for backward compatibility)
-- -----------------------------------------------------
CREATE TABLE `directory_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_id` INT UNSIGNED NOT NULL,
  `reviewer_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_reviewer_provider` (`provider_id`, `reviewer_id`),
  KEY `fk_dr_reviewer_legacy` (`reviewer_id`),
  CONSTRAINT `fk_drv_provider` FOREIGN KEY (`provider_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_drv_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_dr_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: ratings_reviews (more generic, for businesses too)
-- -----------------------------------------------------
CREATE TABLE `ratings_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_id` INT UNSIGNED NOT NULL,
  `reviewer_id` INT UNSIGNED NOT NULL,
  `target_type` ENUM('user','directory','business') NOT NULL DEFAULT 'user',
  `target_id` INT UNSIGNED DEFAULT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT DEFAULT NULL,
  `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_rv_provider` (`provider_id`),
  KEY `fk_rv_reviewer` (`reviewer_id`),
  CONSTRAINT `fk_rv_provider` FOREIGN KEY (`provider_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rv_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_rr_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Table: audit_logs
-- -----------------------------------------------------
CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_action` (`action`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------
-- Seed data
-- -----------------------------------------------------
-- Default Admin account (Email: admin@panipone.local / Password: admin123)
-- Hash will be (re)generated by setup.php on first visit.
INSERT INTO `users`
  (`username`, `password_hash`, `first_name`, `last_name`, `full_name`,
   `email`, `role`, `status`, `account_status`)
VALUES
  ('admin',
   '$2y$10$wH7sN/cYUVgRcvtJlAQJ7uH8DwM6XQGtZ9oc.qVtVHi9wEAfV.tWi',
   'System', 'Administrator', 'System Administrator',
   'admin@panipone.local', 'admin', 'active', 'approved');
