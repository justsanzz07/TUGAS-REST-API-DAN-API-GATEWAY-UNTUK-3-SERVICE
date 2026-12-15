-- Database: db_pesanan
-- Service: Service Pesanan

CREATE DATABASE IF NOT EXISTS `db_pesanan`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_pesanan`;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(50) NOT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `customer_email` VARCHAR(150) NOT NULL,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('pending', 'paid', 'processing', 'shipped', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_order_code` (`order_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL COMMENT 'Referensi logis ke db_katalog_produk.products.id via API',
  `product_name` VARCHAR(150) NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `quantity` INT NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order_id` (`order_id`),
  CONSTRAINT `fk_order_items_order_id`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed data awal untuk pengujian
INSERT INTO `orders` (`id`, `order_code`, `customer_name`, `customer_email`, `total_amount`, `status`) VALUES
(1, 'ORD-20260001', 'Budi Santoso', 'budi.santoso@example.com', 8775000.00, 'paid'),
(2, 'ORD-20260002', 'Siti Aminah', 'siti.aminah@example.com', 1350000.00, 'pending')
ON DUPLICATE KEY UPDATE
  `customer_name` = VALUES(`customer_name`),
  `customer_email` = VALUES(`customer_email`),
  `total_amount` = VALUES(`total_amount`),
  `status` = VALUES(`status`);

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `product_name`, `unit_price`, `quantity`, `subtotal`) VALUES
(1, 1, 1, 'Laptop ASUS VivoBook 14', 8500000.00, 1, 8500000.00),
(2, 1, 2, 'Mouse Wireless Logitech M331', 275000.00, 1, 275000.00),
(3, 2, 3, 'Keyboard Mechanical Keychron K2', 1350000.00, 1, 1350000.00)
ON DUPLICATE KEY UPDATE
  `product_name` = VALUES(`product_name`),
  `unit_price` = VALUES(`unit_price`),
  `quantity` = VALUES(`quantity`),
  `subtotal` = VALUES(`subtotal`);
