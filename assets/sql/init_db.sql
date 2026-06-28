-- Init SQL for Trifter Inventory
-- Creates database, tables, and sample data for local development

CREATE DATABASE IF NOT EXISTS `trifter_inventory` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `trifter_inventory`;

-- Products table
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sku` VARCHAR(64) NOT NULL UNIQUE,
  `barcode_value` VARCHAR(128) NOT NULL UNIQUE,
  `name` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `stock` INT NOT NULL DEFAULT 0,
  `reorder_level` INT NOT NULL DEFAULT 5,
  `is_discontinued` BOOLEAN NOT NULL DEFAULT 0,
  `discontinued_at` TIMESTAMP NULL,
  `first_received_date` DATE NULL,
  `category` VARCHAR(64) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sales records
CREATE TABLE IF NOT EXISTS `sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `quantity` INT NOT NULL,
  `sale_price` DECIMAL(10,2) NOT NULL,
  `total_amount` DECIMAL(10,2) NOT NULL,
  `sold_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock movements (restock, sale, adjustments)
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `change_amount` INT NOT NULL,
  `movement_type` ENUM('sale','adjustment','restock') NOT NULL,
  `note` VARCHAR(255) NULL,
  `unit_cost` DECIMAL(10,2) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Search history
CREATE TABLE IF NOT EXISTS `search_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `search_term` VARCHAR(128) NOT NULL,
  `matched_product_id` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`matched_product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ledger entries for basic accounting
CREATE TABLE IF NOT EXISTS `ledger_entries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `entry_type` ENUM('revenue','expense','adjustment') NOT NULL,
  `category` VARCHAR(64) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Supplier orders / incoming stock
CREATE TABLE IF NOT EXISTS `supplier_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `supplier_name` VARCHAR(128) NOT NULL,
  `supplier_contact` VARCHAR(255) NULL,
  `product_id` INT NOT NULL,
  `quantity` INT NOT NULL,
  `unit_cost` DECIMAL(10,2) NOT NULL,
  `total_cost` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample data (small seed set)
INSERT INTO `products` (sku, barcode_value, name, description, price, stock, reorder_level) VALUES
  ('TRF-001','TRF-001','Wireless Mouse','Ergonomic wireless mouse with fast scrolling.',19.99,45,10),
  ('TRF-002','TRF-002','Keyboard','Compact mechanical keyboard suitable for sales counters.',39.99,18,8),
  ('TRF-003','TRF-003','USB-C Cable','Durable 1-meter cable for modern devices.',7.49,120,15),
  ('TRF-004','TRF-004','Bluetooth Speaker','Portable speaker with 12-hour battery life.',49.99,9,6),
  ('TRF-005','TRF-005','Receipt Paper Roll','Thermal receipt paper for POS printers.',4.50,60,20)
ON DUPLICATE KEY UPDATE name = VALUES(name), price = VALUES(price), stock = VALUES(stock), reorder_level = VALUES(reorder_level);

-- Optional: basic index for common queries
CREATE INDEX idx_products_name ON `products` (`name`(50));
CREATE INDEX idx_sales_sold_at ON `sales` (`sold_at`);
CREATE INDEX idx_stock_movements_created_at ON `stock_movements` (`created_at`);

COMMIT;
