-- ============================================================
-- Trustora SaaS Platform - Complete Database Schema
-- ============================================================
SET NAMES utf8mb4;

-- Customers (pelanggan)
CREATE TABLE IF NOT EXISTS `ts_customers` (
  `id`            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(150)     NOT NULL,
  `email`         VARCHAR(191)     NOT NULL,
  `phone`         VARCHAR(30)      DEFAULT NULL,
  `company`       VARCHAR(150)     DEFAULT NULL,
  `website`       VARCHAR(253)     DEFAULT NULL,
  `password_hash` VARCHAR(255)     NOT NULL,
  `avatar`        VARCHAR(500)     DEFAULT NULL,
  `status`        ENUM('active','suspended','banned') NOT NULL DEFAULT 'active',
  `email_verified` TINYINT(1)     NOT NULL DEFAULT 0,
  `verify_token`  VARCHAR(64)      DEFAULT NULL,
  `reset_token`   VARCHAR(64)      DEFAULT NULL,
  `reset_expires` DATETIME         DEFAULT NULL,
  `last_login`    DATETIME         DEFAULT NULL,
  `last_ip`       VARCHAR(45)      DEFAULT NULL,
  `country`       VARCHAR(60)      DEFAULT 'ID',
  `timezone`      VARCHAR(60)      DEFAULT 'Asia/Jakarta',
  `created_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Licenses
CREATE TABLE IF NOT EXISTS `ts_licenses` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`    BIGINT UNSIGNED NOT NULL,
  `license_key`    VARCHAR(60)     NOT NULL,
  `plan`           ENUM('starter','pro','agency','enterprise') NOT NULL DEFAULT 'starter',
  `billing_cycle`  ENUM('monthly','yearly','lifetime')         NOT NULL DEFAULT 'monthly',
  `status`         ENUM('active','expired','suspended','pending','cancelled') NOT NULL DEFAULT 'pending',
  `max_subscribers` INT UNSIGNED   NOT NULL DEFAULT 5000,
  `max_blast`      INT UNSIGNED    NOT NULL DEFAULT 50000,
  `max_domains`    TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `has_ai`         TINYINT(1)      NOT NULL DEFAULT 0,
  `has_analytics`  TINYINT(1)      NOT NULL DEFAULT 1,
  `has_whitelabel` TINYINT(1)      NOT NULL DEFAULT 0,
  `domain_lock`    VARCHAR(253)    DEFAULT NULL,
  `api_secret`     VARCHAR(128)    NOT NULL,
  `starts_at`      DATETIME        DEFAULT NULL,
  `expires_at`     DATETIME        DEFAULT NULL,
  `last_heartbeat` DATETIME        DEFAULT NULL,
  `total_sent`     BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `total_subscribers` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `license_key` (`license_key`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`),
  KEY `expires_at` (`expires_at`),
  CONSTRAINT `fk_lic_customer` FOREIGN KEY (`customer_id`) REFERENCES `ts_customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orders / Invoices
CREATE TABLE IF NOT EXISTS `ts_orders` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`    BIGINT UNSIGNED NOT NULL,
  `license_id`     BIGINT UNSIGNED DEFAULT NULL,
  `order_number`   VARCHAR(30)     NOT NULL,
  `plan`           ENUM('starter','pro','agency','enterprise') NOT NULL,
  `billing_cycle`  ENUM('monthly','yearly','lifetime')         NOT NULL DEFAULT 'monthly',
  `amount`         DECIMAL(12,2)   NOT NULL,
  `currency`       CHAR(3)         NOT NULL DEFAULT 'IDR',
  `status`         ENUM('pending','paid','expired','failed','refunded') NOT NULL DEFAULT 'pending',
  `payment_method` VARCHAR(50)     DEFAULT NULL,
  `payment_gateway` VARCHAR(30)    NOT NULL DEFAULT 'duitku',
  `gateway_ref`    VARCHAR(191)    DEFAULT NULL,
  `gateway_url`    VARCHAR(500)    DEFAULT NULL,
  `paid_at`        DATETIME        DEFAULT NULL,
  `expires_at`     DATETIME        DEFAULT NULL,
  `notes`          TEXT            DEFAULT NULL,
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `customer_id` (`customer_id`),
  KEY `gateway_ref` (`gateway_ref`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Support Tickets
CREATE TABLE IF NOT EXISTS `ts_tickets` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `subject`     VARCHAR(250)    NOT NULL,
  `message`     TEXT            NOT NULL,
  `status`      ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  `priority`    ENUM('low','normal','high','urgent')           NOT NULL DEFAULT 'normal',
  `admin_reply` TEXT            DEFAULT NULL,
  `replied_at`  DATETIME        DEFAULT NULL,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sessions
CREATE TABLE IF NOT EXISTS `ts_sessions` (
  `id`          VARCHAR(64)     NOT NULL,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `ip`          VARCHAR(45)     DEFAULT NULL,
  `user_agent`  VARCHAR(500)    DEFAULT NULL,
  `expires_at`  DATETIME        NOT NULL,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin users
CREATE TABLE IF NOT EXISTS `ts_admins` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(100)    NOT NULL,
  `email`         VARCHAR(191)    NOT NULL,
  `password_hash` VARCHAR(255)    NOT NULL,
  `role`          ENUM('superadmin','admin','support') NOT NULL DEFAULT 'admin',
  `last_login`    DATETIME        DEFAULT NULL,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usage logs (dari plugin WP)
CREATE TABLE IF NOT EXISTS `ts_usage_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `license_id`  BIGINT UNSIGNED NOT NULL,
  `domain`      VARCHAR(253)    NOT NULL,
  `subscribers` INT UNSIGNED    NOT NULL DEFAULT 0,
  `sent_today`  INT UNSIGNED    NOT NULL DEFAULT 0,
  `failed`      INT UNSIGNED    NOT NULL DEFAULT 0,
  `clicks`      INT UNSIGNED    NOT NULL DEFAULT 0,
  `plugin_ver`  VARCHAR(20)     DEFAULT NULL,
  `php_ver`     VARCHAR(20)     DEFAULT NULL,
  `wp_ver`      VARCHAR(20)     DEFAULT NULL,
  `logged_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `license_id` (`license_id`),
  KEY `logged_at` (`logged_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifications
CREATE TABLE IF NOT EXISTS `ts_notifications` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `type`        VARCHAR(50)     NOT NULL,
  `title`       VARCHAR(200)    NOT NULL,
  `message`     TEXT            NOT NULL,
  `is_read`     TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_id_read` (`customer_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plan pricing config
CREATE TABLE IF NOT EXISTS `ts_plans` (
  `id`           INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `slug`         VARCHAR(30)     NOT NULL,
  `name`         VARCHAR(60)     NOT NULL,
  `price_monthly` DECIMAL(12,2)  NOT NULL DEFAULT 0,
  `price_yearly`  DECIMAL(12,2)  NOT NULL DEFAULT 0,
  `price_lifetime` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `max_subscribers` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_blast`    INT UNSIGNED    NOT NULL DEFAULT 0,
  `max_domains`  TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `has_ai`       TINYINT(1)      NOT NULL DEFAULT 0,
  `has_analytics` TINYINT(1)     NOT NULL DEFAULT 1,
  `has_whitelabel` TINYINT(1)    NOT NULL DEFAULT 0,
  `is_active`    TINYINT(1)      NOT NULL DEFAULT 1,
  `sort_order`   INT             NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed plans (IDR pricing)
INSERT INTO `ts_plans` (slug, name, price_monthly, price_yearly, price_lifetime, max_subscribers, max_blast, max_domains, has_ai, has_analytics, has_whitelabel, sort_order) VALUES
('starter',    'Starter',    149000,  1490000,  2990000,    5000,    50000,  1, 0, 1, 0, 1),
('pro',        'Pro',        299000,  2990000,  5990000,   50000,  9999999,  3, 1, 1, 0, 2),
('agency',     'Agency',     799000,  7990000, 14990000,  500000,  9999999, 10, 1, 1, 1, 3),
('enterprise', 'Enterprise', 1999000,19990000, 39990000, 9999999,  9999999,999, 1, 1, 1, 4)
ON DUPLICATE KEY UPDATE name=VALUES(name);

-- Seed superadmin (password: admin123 - CHANGE IN PRODUCTION)
INSERT INTO `ts_admins` (name, email, password_hash, role) VALUES
('Super Admin', 'admin@trustora.io', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'superadmin')
ON DUPLICATE KEY UPDATE name=VALUES(name);
