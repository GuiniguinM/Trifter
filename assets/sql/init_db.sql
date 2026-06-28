-- Init SQL for Trifter Inventory
-- Creates database, tables, and sample data for local development
-- Init SQL for Trifter Inventory
-- Clean deployment script: drops existing database and recreates schema

SET FOREIGN_KEY_CHECKS = 0;
DROP DATABASE IF EXISTS `trifter_inventory`;
CREATE DATABASE `trifter_inventory` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `trifter_inventory`;

-- Products table (parent)
CREATE TABLE `products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sku` VARCHAR(64) NOT NULL UNIQUE,
  `barcode_value` VARCHAR(128) NOT NULL UNIQUE,
  `name` VARCHAR(128) NOT NULL,
  `description` TEXT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `stock` INT NOT NULL DEFAULT 0,
  `reorder_level` INT NOT NULL DEFAULT 5,
  `is_discontinued` TINYINT(1) NOT NULL DEFAULT 0,
  `discontinued_at` TIMESTAMP NULL,
  `first_received_date` DATE NULL,
  `category` VARCHAR(64) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ledger entries for basic accounting (independent)
CREATE TABLE `ledger_entries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `entry_type` ENUM('revenue','expense','adjustment') NOT NULL,
  `category` VARCHAR(64) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sales records (references products)
CREATE TABLE `sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `quantity` INT NOT NULL,
  `sale_price` DECIMAL(10,2) NOT NULL,
  `total_amount` DECIMAL(10,2) NOT NULL,
  `sold_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sales_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock movements (restock, sale, adjustments)
CREATE TABLE `stock_movements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `change_amount` INT NOT NULL,
  `movement_type` ENUM('sale','adjustment','restock') NOT NULL,
  `note` VARCHAR(255) NULL,
  `unit_cost` DECIMAL(10,2) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_stockmov_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Supplier orders / incoming stock
CREATE TABLE `supplier_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `supplier_name` VARCHAR(128) NOT NULL,
  `supplier_contact` VARCHAR(255) NULL,
  `product_id` INT NOT NULL,
  `quantity` INT NOT NULL,
  `unit_cost` DECIMAL(10,2) NOT NULL,
  `total_cost` DECIMAL(12,2) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_supplier_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Search history
CREATE TABLE `search_history` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `search_term` VARCHAR(128) NOT NULL,
  `matched_product_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_search_product` FOREIGN KEY (`matched_product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Indexes for common queries
CREATE INDEX `idx_products_name` ON `products` (`name`(50));
CREATE INDEX `idx_sales_sold_at` ON `sales` (`sold_at`);
CREATE INDEX `idx_stock_movements_created_at` ON `stock_movements` (`created_at`);

SET FOREIGN_KEY_CHECKS = 1;

-- No seed/sample data in this clean deployment script.

COMMIT;
