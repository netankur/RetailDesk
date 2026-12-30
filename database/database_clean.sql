-- ============================================================================
-- MSME Shop Management, Inventory & POS Billing System
-- Complete Normalized MySQL 8+ Database Schema & Sample Data
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `msme_pos` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `msme_pos`;

-- ----------------------------------------------------------------------------
-- 1. ROLES & PERMISSIONS
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `user_permissions`;
DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `api_tokens`;
DROP TABLE IF EXISTS `password_resets`;
DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `cash_transactions`;
DROP TABLE IF EXISTS `cash_registers`;
DROP TABLE IF EXISTS `expenses`;
DROP TABLE IF EXISTS `expense_categories`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `sale_return_items`;
DROP TABLE IF EXISTS `sale_returns`;
DROP TABLE IF EXISTS `sale_items`;
DROP TABLE IF EXISTS `sales`;
DROP TABLE IF EXISTS `held_bills`;
DROP TABLE IF EXISTS `purchase_return_items`;
DROP TABLE IF EXISTS `purchase_returns`;
DROP TABLE IF EXISTS `purchase_items`;
DROP TABLE IF EXISTS `purchases`;
DROP TABLE IF EXISTS `stock_movements`;
DROP TABLE IF EXISTS `stock`;
DROP TABLE IF EXISTS `product_barcodes`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `suppliers`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;

CREATE TABLE `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(60) NOT NULL UNIQUE,
    `slug` VARCHAR(60) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `is_system` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `module` VARCHAR(60) NOT NULL,
    `description` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
    `role_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `phone` VARCHAR(30) NULL,
    `password` VARCHAR(255) NOT NULL,
    `avatar` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_role` (`role_id`),
    INDEX `idx_users_active` (`is_active`),
    CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_permissions` (
    `user_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    `granted` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`user_id`, `permission_id`),
    CONSTRAINT `fk_up_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_up_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `api_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `device_name` VARCHAR(120) NULL,
    `last_used_at` DATETIME NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_api_tokens_user` (`user_id`),
    INDEX `idx_api_tokens_expires` (`expires_at`),
    CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_resets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pr_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rate_limits` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rate_key` VARCHAR(191) NOT NULL UNIQUE,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `reset_at` DATETIME NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. CATEGORIES & PRODUCTS
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED NULL,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(140) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `image` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `updated_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_categories_parent` (`parent_id`),
    INDEX `idx_categories_active` (`is_active`),
    CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT UNSIGNED NOT NULL,
    `subcategory_id` INT UNSIGNED NULL,
    `name` VARCHAR(180) NOT NULL,
    `sku` VARCHAR(80) NOT NULL UNIQUE,
    `barcode` VARCHAR(100) NULL UNIQUE,
    `brand` VARCHAR(100) NULL,
    `description` TEXT NULL,
    `unit` ENUM('Piece','Box','Packet','Kg','Gram','Litre','Ml','Meter','Dozen') NOT NULL DEFAULT 'Piece',
    `purchase_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `mrp` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `wholesale_price` DECIMAL(12,2) NULL DEFAULT NULL,
    `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `is_taxable` TINYINT(1) NOT NULL DEFAULT 1,
    `hsn_code` VARCHAR(20) NULL,
    `min_stock_alert` DECIMAL(12,3) NOT NULL DEFAULT 5.000,
    `image` VARCHAR(255) NULL,
    `expiry_date` DATE NULL,
    `batch_number` VARCHAR(60) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `updated_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_products_category` (`category_id`),
    INDEX `idx_products_name` (`name`),
    INDEX `idx_products_active` (`is_active`),
    CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_products_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_barcodes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT UNSIGNED NOT NULL,
    `barcode` VARCHAR(100) NOT NULL UNIQUE,
    `label` VARCHAR(80) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pb_product` (`product_id`),
    CONSTRAINT `fk_pb_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. SUPPLIERS & CUSTOMERS
-- ----------------------------------------------------------------------------
CREATE TABLE `suppliers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `company_name` VARCHAR(150) NULL,
    `phone` VARCHAR(30) NULL,
    `email` VARCHAR(150) NULL,
    `address` TEXT NULL,
    `gstin` VARCHAR(20) NULL,
    `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_suppliers_name` (`name`),
    INDEX `idx_suppliers_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(30) NULL,
    `email` VARCHAR(150) NULL,
    `address` TEXT NULL,
    `gstin` VARCHAR(20) NULL,
    `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `is_walk_in` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_customers_name` (`name`),
    INDEX `idx_customers_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. INVENTORY / STOCK
-- ----------------------------------------------------------------------------
CREATE TABLE `stock` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT UNSIGNED NOT NULL,
    `location_code` VARCHAR(40) NOT NULL DEFAULT 'MAIN',
    `quantity` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_stock_product_location` (`product_id`, `location_code`),
    CONSTRAINT `fk_stock_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_movements` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT UNSIGNED NOT NULL,
    `location_code` VARCHAR(40) NOT NULL DEFAULT 'MAIN',
    `movement_type` ENUM(
        'opening_stock',
        'purchase',
        'purchase_cancel',
        'purchase_return',
        'sale',
        'sale_cancel',
        'sale_return',
        'adjustment_in',
        'adjustment_out',
        'transfer_in',
        'transfer_out'
    ) NOT NULL,
    `quantity` DECIMAL(12,3) NOT NULL,
    `before_quantity` DECIMAL(12,3) NOT NULL,
    `after_quantity` DECIMAL(12,3) NOT NULL,
    `unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `reference_type` VARCHAR(40) NULL,
    `reference_id` BIGINT UNSIGNED NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sm_product` (`product_id`),
    INDEX `idx_sm_type` (`movement_type`),
    INDEX `idx_sm_ref` (`reference_type`, `reference_id`),
    INDEX `idx_sm_created` (`created_at`),
    CONSTRAINT `fk_sm_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. PURCHASES & PURCHASE RETURNS
-- ----------------------------------------------------------------------------
CREATE TABLE `purchases` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(60) NOT NULL UNIQUE,
    `supplier_invoice_no` VARCHAR(60) NULL,
    `supplier_id` INT UNSIGNED NOT NULL,
    `purchase_date` DATE NOT NULL,
    `status` ENUM('draft','confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
    `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
    `discount_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `grand_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `updated_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_purchases_supplier` (`supplier_id`),
    INDEX `idx_purchases_date` (`purchase_date`),
    INDEX `idx_purchases_status` (`status`),
    CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_items` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `purchase_id` BIGINT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(12,3) NOT NULL,
    `returned_quantity` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(12,2) NOT NULL,
    INDEX `idx_pi_purchase` (`purchase_id`),
    INDEX `idx_pi_product` (`product_id`),
    CONSTRAINT `fk_pi_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pi_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_returns` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `return_number` VARCHAR(60) NOT NULL UNIQUE,
    `purchase_id` BIGINT UNSIGNED NOT NULL,
    `supplier_id` INT UNSIGNED NOT NULL,
    `return_date` DATE NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `reason` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pr_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_pr_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `purchase_return_items` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `purchase_return_id` BIGINT UNSIGNED NOT NULL,
    `purchase_item_id` BIGINT UNSIGNED NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(12,3) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `line_total` DECIMAL(12,2) NOT NULL,
    CONSTRAINT `fk_pri_return` FOREIGN KEY (`purchase_return_id`) REFERENCES `purchase_returns`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pri_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. SALES, SALE RETURNS & HELD BILLS
-- ----------------------------------------------------------------------------
CREATE TABLE `sales` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(60) NOT NULL UNIQUE,
    `customer_id` INT UNSIGNED NOT NULL,
    `sale_date` DATETIME NOT NULL,
    `status` ENUM('completed','cancelled','returned','partially_returned') NOT NULL DEFAULT 'completed',
    `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `item_discount_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
    `discount_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `cgst_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `grand_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `cost_of_goods_sold` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `change_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'paid',
    `notes` TEXT NULL,
    `cancel_reason` VARCHAR(255) NULL,
    `cancelled_by` INT UNSIGNED NULL,
    `cancelled_at` DATETIME NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sales_customer` (`customer_id`),
    INDEX `idx_sales_date` (`sale_date`),
    INDEX `idx_sales_status` (`status`),
    INDEX `idx_sales_cashier` (`created_by`),
    CONSTRAINT `fk_sales_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sale_items` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sale_id` BIGINT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `product_name` VARCHAR(180) NOT NULL,
    `sku` VARCHAR(80) NOT NULL,
    `quantity` DECIMAL(12,3) NOT NULL,
    `returned_quantity` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
    `discount_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(12,2) NOT NULL,
    INDEX `idx_si_sale` (`sale_id`),
    INDEX `idx_si_product` (`product_id`),
    CONSTRAINT `fk_si_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_si_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sale_returns` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `return_number` VARCHAR(60) NOT NULL UNIQUE,
    `sale_id` BIGINT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `return_date` DATETIME NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `refund_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `refund_method` ENUM('Cash','UPI','Card','Bank Transfer','Credit','Other') NOT NULL DEFAULT 'Cash',
    `reason` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sr_sale` (`sale_id`),
    CONSTRAINT `fk_sr_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_sr_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sale_return_items` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sale_return_id` BIGINT UNSIGNED NOT NULL,
    `sale_item_id` BIGINT UNSIGNED NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(12,3) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `line_total` DECIMAL(12,2) NOT NULL,
    CONSTRAINT `fk_sri_return` FOREIGN KEY (`sale_return_id`) REFERENCES `sale_returns`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sri_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `held_bills` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `reference_label` VARCHAR(100) NOT NULL,
    `customer_id` INT UNSIGNED NULL,
    `payload_json` LONGTEXT NOT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. PAYMENTS, EXPENSES & CASH REGISTER
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `receipt_number` VARCHAR(60) NOT NULL UNIQUE,
    `payment_type` ENUM('sale','purchase','customer_payment','supplier_payment','sale_refund','purchase_refund') NOT NULL,
    `direction` ENUM('in','out') NOT NULL,
    `party_type` ENUM('customer','supplier') NOT NULL,
    `party_id` INT UNSIGNED NOT NULL,
    `reference_type` VARCHAR(40) NULL,
    `reference_id` BIGINT UNSIGNED NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('Cash','UPI','Card','Bank Transfer','Other') NOT NULL DEFAULT 'Cash',
    `payment_date` DATETIME NOT NULL,
    `transaction_ref` VARCHAR(100) NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_payments_party` (`party_type`, `party_id`),
    INDEX `idx_payments_ref` (`reference_type`, `reference_id`),
    INDEX `idx_payments_date` (`payment_date`),
    INDEX `idx_payments_method` (`payment_method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `expense_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `expenses` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `expense_category_id` INT UNSIGNED NOT NULL,
    `expense_date` DATE NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('Cash','UPI','Card','Bank Transfer','Other') NOT NULL DEFAULT 'Cash',
    `reference_no` VARCHAR(80) NULL,
    `description` VARCHAR(255) NULL,
    `status` ENUM('active','reversed') NOT NULL DEFAULT 'active',
    `reversed_reason` VARCHAR(255) NULL,
    `reversed_by` INT UNSIGNED NULL,
    `reversed_at` DATETIME NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_expenses_cat` (`expense_category_id`),
    INDEX `idx_expenses_date` (`expense_date`),
    CONSTRAINT `fk_expenses_cat` FOREIGN KEY (`expense_category_id`) REFERENCES `expense_categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cash_registers` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `opened_at` DATETIME NOT NULL,
    `closed_at` DATETIME NULL,
    `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `expected_closing_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `actual_closing_balance` DECIMAL(12,2) NULL DEFAULT NULL,
    `difference_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
    `notes` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cr_user` (`user_id`),
    INDEX `idx_cr_status` (`status`),
    CONSTRAINT `fk_cr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cash_transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `cash_register_id` BIGINT UNSIGNED NOT NULL,
    `type` ENUM('sale','purchase','expense','deposit','withdrawal','refund') NOT NULL,
    `direction` ENUM('in','out') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `reference_type` VARCHAR(40) NULL,
    `reference_id` BIGINT UNSIGNED NULL,
    `description` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ct_register` (`cash_register_id`),
    CONSTRAINT `fk_ct_register` FOREIGN KEY (`cash_register_id`) REFERENCES `cash_registers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. SETTINGS & AUDIT LOGS
-- ----------------------------------------------------------------------------
CREATE TABLE `settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL UNIQUE,
    `setting_value` TEXT NULL,
    `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(60) NULL,
    `entity_id` BIGINT UNSIGNED NULL,
    `description` VARCHAR(255) NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_user` (`user_id`),
    INDEX `idx_audit_action` (`action`),
    INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ============================================================================
-- CLEAN SEED DATA (System Roles, Permissions, Super Admin & Defaults Only)
-- ============================================================================

INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin', 'super_admin', 'Full unrestricted system access', 1),
(2, 'Shop Owner', 'shop_owner', 'Full business access including reports and settings', 1),
(3, 'Manager', 'manager', 'Manage sales, purchases, inventory, customers, and reports', 1),
(4, 'Cashier', 'cashier', 'POS billing, sales viewing, and customer lookup', 1),
(5, 'Inventory Staff', 'inventory_staff', 'Manage products, categories, stock, and purchases', 1);

INSERT INTO `permissions` (`name`, `slug`, `module`) VALUES
('View Dashboard', 'dashboard.view', 'dashboard'),
('Access POS Billing', 'pos.access', 'pos'),
('Edit POS Price', 'pos.edit_price', 'pos'),
('Apply POS Discount', 'pos.discount', 'pos'),
('View Sales', 'sales.view', 'sales'),
('Create Sales', 'sales.create', 'sales'),
('Cancel Sales', 'sales.cancel', 'sales'),
('Return Sales', 'sales.return', 'sales'),
('View Categories', 'categories.view', 'categories'),
('Add Categories', 'categories.create', 'categories'),
('Edit Categories', 'categories.edit', 'categories'),
('Delete Categories', 'categories.delete', 'categories'),
('View Products', 'products.view', 'products'),
('Add Products', 'products.create', 'products'),
('Edit Products', 'products.edit', 'products'),
('Delete Products', 'products.delete', 'products'),
('View Inventory', 'inventory.view', 'inventory'),
('Adjust Inventory', 'inventory.adjust', 'inventory'),
('View Purchases', 'purchases.view', 'purchases'),
('Manage Purchases', 'purchases.manage', 'purchases'),
('View Suppliers', 'suppliers.view', 'suppliers'),
('Add Suppliers', 'suppliers.create', 'suppliers'),
('Edit Suppliers', 'suppliers.edit', 'suppliers'),
('Delete Suppliers', 'suppliers.delete', 'suppliers'),
('View Customers', 'customers.view', 'customers'),
('Add Customers', 'customers.create', 'customers'),
('Edit Customers', 'customers.edit', 'customers'),
('Delete Customers', 'customers.delete', 'customers'),
('View Payments', 'payments.view', 'payments'),
('Manage Payments', 'payments.manage', 'payments'),
('View Expenses', 'expenses.view', 'expenses'),
('Add Expenses', 'expenses.create', 'expenses'),
('Edit Expenses', 'expenses.edit', 'expenses'),
('Delete Expenses', 'expenses.delete', 'expenses'),
('View Reports', 'reports.view', 'reports'),
('Manage Cash Register', 'cash_register.manage', 'cash_register'),
('Manage Users & Roles', 'users.manage', 'users'),
('Manage Settings', 'settings.manage', 'settings');

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, `id` FROM `permissions`;

-- Default Super Admin (Email: admin@msmeshop.local | Password: password)
INSERT INTO `users` (`id`, `role_id`, `name`, `email`, `phone`, `password`, `is_active`) VALUES
(1, 1, 'Super Admin', 'admin@msmeshop.local', '9876543210', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1);

-- Default Walk-in Customer
INSERT INTO `customers` (`id`, `name`, `is_walk_in`, `opening_balance`) VALUES
(1, 'Walk-in Customer', 1, 0.00);

-- Default Expense Categories
INSERT INTO `expense_categories` (`id`, `name`, `description`) VALUES
(1, 'Rent', 'Shop rent and lease payments'),
(2, 'Electricity', 'Electricity and power bills'),
(3, 'Internet', 'Broadband and mobile recharge'),
(4, 'Salary', 'Staff salaries and wages'),
(5, 'Transport', 'Delivery and freight charges'),
(6, 'Maintenance', 'Repairs and shop maintenance'),
(7, 'Packaging', 'Carry bags, boxes, and labels'),
(8, 'Miscellaneous', 'Other general expenses');

-- Default Settings
INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('shop_name', 'My Retail Shop', 'general'),
('shop_logo', '', 'general'),
('shop_address', '', 'general'),
('shop_phone', '', 'general'),
('shop_email', '', 'general'),
('shop_gstin', '', 'tax'),
('currency', 'INR', 'general'),
('currency_symbol', '₹', 'general'),
('gst_enabled', '1', 'tax'),
('gst_type', 'cgst_sgst', 'tax'),
('invoice_prefix', 'INV-', 'invoice'),
('purchase_prefix', 'PUR-', 'invoice'),
('payment_prefix', 'PAY-', 'invoice'),
('invoice_next_number', '1001', 'invoice'),
('receipt_footer', 'Thank you for shopping with us!', 'invoice'),
('thermal_printer_width', '80mm', 'invoice'),
('default_payment_method', 'Cash', 'pos'),
('low_stock_threshold', '5', 'inventory'),
('allow_negative_stock', '0', 'inventory'),
('date_format', 'd-m-Y', 'general'),
('timezone', 'Asia/Kolkata', 'general');

SET FOREIGN_KEY_CHECKS = 1;
