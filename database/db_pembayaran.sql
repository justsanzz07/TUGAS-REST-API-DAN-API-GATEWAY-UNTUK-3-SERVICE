-- Database: db_pembayaran
-- Service: Service Pembayaran

CREATE DATABASE IF NOT EXISTS `db_pembayaran`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_pembayaran`;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_code` VARCHAR(50) NOT NULL,
  `order_id` INT UNSIGNED NOT NULL COMMENT 'Referensi logis ke db_pesanan.orders.id via API',
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('bank_transfer', 'e_wallet', 'credit_card', 'qris') NOT NULL,
  `status` ENUM('pending', 'success', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
  `paid_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_payment_code` (`payment_code`),
  KEY `idx_payments_order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed data awal untuk pengujian
INSERT INTO `payments` (`id`, `payment_code`, `order_id`, `amount`, `payment_method`, `status`, `paid_at`) VALUES
(1, 'PAY-20260001', 1, 8775000.00, 'bank_transfer', 'success', '2026-12-14 10:15:00')
ON DUPLICATE KEY UPDATE
  `amount` = VALUES(`amount`),
  `payment_method` = VALUES(`payment_method`),
  `status` = VALUES(`status`),
  `paid_at` = VALUES(`paid_at`);
