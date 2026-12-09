-- ============================================================
-- Migration: Add menu approval columns & logs table
-- Run this once on meal_db to enable the menu approval workflow
-- Safe to run multiple times (guards each step with IF NOT EXISTS checks)
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ── Step 1: Add id AUTO_INCREMENT PRIMARY KEY to daily_menu ──────────
-- If `id` column doesn't exist yet, we must:
--   a) drop the old PRIMARY KEY (menu_date), then
--   b) add id as the new PK, then
--   c) add UNIQUE KEY on menu_date
-- This is done in a single ALTER to avoid intermediate invalid state.

SET @has_id = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'daily_menu'
      AND COLUMN_NAME  = 'id'
);

-- Check if menu_date is currently the PRIMARY KEY
SET @menu_date_is_pk = (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'daily_menu'
      AND COLUMN_NAME  = 'menu_date'
      AND CONSTRAINT_NAME = 'PRIMARY'
);

-- If id does not exist and menu_date is PK: drop PK + add id + add unique on menu_date
SET @sql = IF(@has_id = 0 AND @menu_date_is_pk > 0,
    'ALTER TABLE daily_menu DROP PRIMARY KEY, ADD COLUMN id INT AUTO_INCREMENT PRIMARY KEY FIRST, ADD UNIQUE KEY uk_menu_date (menu_date)',
    IF(@has_id = 0,
        'ALTER TABLE daily_menu ADD COLUMN id INT AUTO_INCREMENT PRIMARY KEY FIRST',
        'SELECT 1 -- id already exists'
    )
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── Step 2: Add workflow columns ──────────────────────────────────────

-- submitted_by
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND COLUMN_NAME='submitted_by');
SET @sql = IF(@col_exists=0, 'ALTER TABLE daily_menu ADD COLUMN submitted_by INT NULL AFTER approval_status', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- submitted_at
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND COLUMN_NAME='submitted_at');
SET @sql = IF(@col_exists=0, 'ALTER TABLE daily_menu ADD COLUMN submitted_at DATETIME NULL AFTER submitted_by', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- approved_by
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND COLUMN_NAME='approved_by');
SET @sql = IF(@col_exists=0, 'ALTER TABLE daily_menu ADD COLUMN approved_by INT NULL AFTER submitted_at', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- approved_at
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND COLUMN_NAME='approved_at');
SET @sql = IF(@col_exists=0, 'ALTER TABLE daily_menu ADD COLUMN approved_at DATETIME NULL AFTER approved_by', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- rejection_reason
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND COLUMN_NAME='rejection_reason');
SET @sql = IF(@col_exists=0, 'ALTER TABLE daily_menu ADD COLUMN rejection_reason TEXT NULL AFTER approved_at', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Ensure menu_date has UNIQUE constraint (in case it was added without it)
SET @idx_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='daily_menu' AND INDEX_NAME='uk_menu_date');
SET @sql = IF(@idx_exists=0, 'ALTER TABLE daily_menu ADD UNIQUE KEY uk_menu_date (menu_date)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── Step 3: Create menu_approval_logs table ───────────────────────────
CREATE TABLE IF NOT EXISTS menu_approval_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    menu_id     INT NOT NULL,
    menu_date   DATE NOT NULL,
    action      VARCHAR(50) NOT NULL COMMENT 'submitted, approved, rejected',
    action_by   INT NULL,
    comments    TEXT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_menu_id (menu_id),
    INDEX idx_menu_date (menu_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ── Verify (run manually to check) ───────────────────────────────────
-- SELECT COLUMN_NAME, COLUMN_KEY FROM INFORMATION_SCHEMA.COLUMNS
-- WHERE TABLE_NAME='daily_menu' AND TABLE_SCHEMA=DATABASE()
-- ORDER BY ORDINAL_POSITION;
-- SHOW TABLES LIKE 'menu_approval_logs';
