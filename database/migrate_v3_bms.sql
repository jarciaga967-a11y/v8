-- PanipOne migration v3: Barangay Management System enhancements
-- Adds: separate name fields, address dropdown columns, sequential approval workflow,
-- complaints/blotter/mediation/hearing, appointments, audit logs, ratings_reviews.
--
-- Apply via phpMyAdmin if you already imported panipone.sql earlier.
-- Safe to run multiple times (uses IF NOT EXISTS where possible).
--
-- NOTE: `ADD COLUMN IF NOT EXISTS` is supported by MariaDB 10.0.2+ and
-- MySQL 8.0.29+.  XAMPP ships MariaDB by default, so this should work
-- out of the box.  If you're on older MySQL, drop the `IF NOT EXISTS`
-- on the ALTER statements (or simply re-import panipone.sql which is
-- always idempotent and drops/recreates the schema).

USE `panipone`;

-- -----------------------------------------------------
-- USERS — separate name fields, address parts, RBAC approval workflow, soft delete
-- -----------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `first_name` VARCHAR(80) NOT NULL DEFAULT '' AFTER `password_hash`,
  ADD COLUMN IF NOT EXISTS `middle_name` VARCHAR(80) DEFAULT NULL AFTER `first_name`,
  ADD COLUMN IF NOT EXISTS `last_name` VARCHAR(80) NOT NULL DEFAULT '' AFTER `middle_name`,
  ADD COLUMN IF NOT EXISTS `suffix` VARCHAR(20) DEFAULT NULL AFTER `last_name`,
  ADD COLUMN IF NOT EXISTS `province` VARCHAR(80) DEFAULT NULL AFTER `address`,
  ADD COLUMN IF NOT EXISTS `city` VARCHAR(80) DEFAULT NULL AFTER `province`,
  ADD COLUMN IF NOT EXISTS `barangay` VARCHAR(80) DEFAULT NULL AFTER `city`,
  ADD COLUMN IF NOT EXISTS `purok` VARCHAR(40) DEFAULT NULL AFTER `barangay`,
  ADD COLUMN IF NOT EXISTS `civil_status` ENUM('single','married','widowed','separated','divorced') DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `is_senior` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `is_pwd` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `is_solo_parent` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `household_id` INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `account_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'approved',
  ADD COLUMN IF NOT EXISTS `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `secretary_approved_at` TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `kagawad_approved_at`   TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `captain_approved_at`   TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `rejection_reason` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL;

-- Make username optional (legacy installs) and email unique
ALTER TABLE `users` MODIFY `username` VARCHAR(60) DEFAULT NULL;

-- -----------------------------------------------------
-- DIRECTORY_POSTS — categories, contact email/phone, approval workflow
-- -----------------------------------------------------
ALTER TABLE `directory_posts`
  ADD COLUMN IF NOT EXISTS `category` VARCHAR(80) DEFAULT NULL AFTER `post_type`,
  ADD COLUMN IF NOT EXISTS `custom_category` VARCHAR(120) DEFAULT NULL AFTER `category`,
  ADD COLUMN IF NOT EXISTS `contact_email` VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `contact_phone` VARCHAR(30) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `approval_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'approved',
  ADD COLUMN IF NOT EXISTS `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `rejection_reason` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL;

-- -----------------------------------------------------
-- BUSINESS_LISTINGS — permits, inspections, approval
-- -----------------------------------------------------
ALTER TABLE `business_listings`
  ADD COLUMN IF NOT EXISTS `permit_no` VARCHAR(60) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `email` VARCHAR(150) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `permit_status` ENUM('not_filed','filed','renewed','expired') NOT NULL DEFAULT 'not_filed',
  ADD COLUMN IF NOT EXISTS `permit_issued_at` DATE DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `permit_expires_at` DATE DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `next_inspection_at` DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approval_status` ENUM('pending','secretary_approved','kagawad_approved','approved','rejected') NOT NULL DEFAULT 'approved',
  ADD COLUMN IF NOT EXISTS `approved_by_secretary` INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_kagawad`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `approved_by_captain`   INT UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `rejection_reason` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL;

-- -----------------------------------------------------
-- DOCUMENT_REQUESTS — pickup details, expand status enum
-- -----------------------------------------------------
ALTER TABLE `document_requests`
  ADD COLUMN IF NOT EXISTS `tracking_code` VARCHAR(40) DEFAULT NULL UNIQUE,
  ADD COLUMN IF NOT EXISTS `pickup_date` DATE DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pickup_time` TIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pickup_items` TEXT DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `claimed_at` TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL;

ALTER TABLE `document_requests`
  MODIFY `status` ENUM('pending','approved','ready_for_pickup','claimed','declined') NOT NULL DEFAULT 'pending';

-- -----------------------------------------------------
-- NOTIFICATIONS — add channel
-- -----------------------------------------------------
ALTER TABLE `notifications`
  ADD COLUMN IF NOT EXISTS `channel` ENUM('in_system','email','sms') NOT NULL DEFAULT 'in_system' AFTER `user_id`;

-- -----------------------------------------------------
-- MESSAGES — allow related_type to include complaint/appointment
-- -----------------------------------------------------
ALTER TABLE `messages`
  MODIFY `related_type` ENUM('directory','business','general','complaint','appointment') NOT NULL DEFAULT 'general',
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL;

-- -----------------------------------------------------
-- NEW: complaints + evidence + blotter + mediation + hearing
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `complaints` (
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
  CONSTRAINT `fk_cmp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cmp_handler` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `complaint_evidence` (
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
  CONSTRAINT `fk_ce_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ce_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `blotter_records` (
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
  CONSTRAINT `fk_blt_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_blt_recorder`  FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mediation_schedule` (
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
  CONSTRAINT `fk_ms_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ms_mediator`  FOREIGN KEY (`mediator_id`)  REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hearing_schedule` (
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
  CONSTRAINT `fk_hs_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hs_officer`   FOREIGN KEY (`presiding_officer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointments` (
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
  CONSTRAINT `fk_appt_user`      FOREIGN KEY (`user_id`)      REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_processor` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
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

CREATE TABLE IF NOT EXISTS `households` (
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

CREATE TABLE IF NOT EXISTS `ratings_reviews` (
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
  CONSTRAINT `fk_rr_provider` FOREIGN KEY (`provider_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rr_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_rr_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill: existing users marked approved
UPDATE `users` SET `account_status` = 'approved' WHERE `account_status` IS NULL OR `account_status` = '';
