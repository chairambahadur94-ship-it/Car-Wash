-- NexaPlant MES Database Schema
-- MariaDB / MySQL (InnoDB, utf8mb4)

CREATE DATABASE IF NOT EXISTS `nexaplant_mes`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `nexaplant_mes`;

-- 1. Users table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('Admin', 'Supervisor', 'Operator') NOT NULL DEFAULT 'Operator',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Machines table
CREATE TABLE IF NOT EXISTS `machines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `machine_name` VARCHAR(120) NOT NULL,
    `machine_code` VARCHAR(50) NOT NULL,
    `machine_type` VARCHAR(80) NOT NULL,
    `status` ENUM('Active', 'Idle', 'Maintenance', 'Offline') NOT NULL DEFAULT 'Active',
    `location` VARCHAR(120) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_machines_code` (`machine_code`),
    KEY `idx_machines_status` (`status`),
    KEY `idx_machines_type` (`machine_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Work Orders table
CREATE TABLE IF NOT EXISTS `work_orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_number` VARCHAR(40) NOT NULL,
    `product_name` VARCHAR(150) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `completed_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `machine_id` INT UNSIGNED NOT NULL,
    `assigned_operator` INT UNSIGNED NULL,
    `priority` ENUM('Low', 'Medium', 'High', 'Critical') NOT NULL DEFAULT 'Medium',
    `status` ENUM('Pending', 'In Progress', 'Completed', 'On Hold') NOT NULL DEFAULT 'Pending',
    `start_date` DATE NOT NULL,
    `due_date` DATE NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_work_orders_number` (`order_number`),
    KEY `idx_work_orders_machine` (`machine_id`),
    KEY `idx_work_orders_operator` (`assigned_operator`),
    KEY `idx_work_orders_status` (`status`),
    KEY `idx_work_orders_priority` (`priority`),
    KEY `idx_work_orders_due_date` (`due_date`),
    CONSTRAINT `fk_work_orders_machine`
        FOREIGN KEY (`machine_id`) REFERENCES `machines` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_work_orders_operator`
        FOREIGN KEY (`assigned_operator`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Production Logs table
CREATE TABLE IF NOT EXISTS `production_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `work_order_id` INT UNSIGNED NOT NULL,
    `produced_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `rejected_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT NULL,
    `recorded_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_production_logs_work_order` (`work_order_id`),
    KEY `idx_production_logs_recorded_by` (`recorded_by`),
    KEY `idx_production_logs_created_at` (`created_at`),
    CONSTRAINT `fk_production_logs_work_order`
        FOREIGN KEY (`work_order_id`) REFERENCES `work_orders` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_production_logs_user`
        FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Downtime Logs table
CREATE TABLE IF NOT EXISTS `downtime_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `machine_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `start_time` DATETIME NOT NULL,
    `end_time` DATETIME NULL,
    `status` ENUM('Active', 'Resolved') NOT NULL DEFAULT 'Active',
    `recorded_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_downtime_logs_machine` (`machine_id`),
    KEY `idx_downtime_logs_status` (`status`),
    KEY `idx_downtime_logs_start_time` (`start_time`),
    KEY `idx_downtime_logs_recorded_by` (`recorded_by`),
    CONSTRAINT `fk_downtime_logs_machine`
        FOREIGN KEY (`machine_id`) REFERENCES `machines` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_downtime_logs_user`
        FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
