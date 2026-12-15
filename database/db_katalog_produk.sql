-- Database: db_katalog_produk
-- Service: Service Katalog Produk

CREATE DATABASE IF NOT EXISTS `db_katalog_produk`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_katalog_produk`;

CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sku` VARCHAR(50) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `price` DECIMAL(12,2) NOT NULL,
  `stock` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed data awal untuk pengujian
INSERT INTO `products` (`sku`, `name`, `description`, `price`, `stock`) VALUES
('PRD-001', 'Laptop ASUS VivoBook 14', 'Laptop ringan dengan prosesor Intel Core i5, RAM 8GB, SSD 512GB', 8500000.00, 15),
('PRD-002', 'Mouse Wireless Logitech M331', 'Mouse silent click dengan koneksi wireless 2.4GHz', 275000.00, 40),
('PRD-003', 'Keyboard Mechanical Keychron K2', 'Keyboard mechanical wireless dengan switch Brown', 1350000.00, 20),
('PRD-004', 'Monitor LG UltraGear 24 Inch', 'Monitor IPS 144Hz Full HD untuk produktivitas dan gaming', 2450000.00, 10)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `price` = VALUES(`price`),
  `stock` = VALUES(`stock`);
