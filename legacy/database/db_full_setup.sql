-- Complete Database Setup for Smart Meal Management System
-- Correct schema matching the actual application code

SET FOREIGN_KEY_CHECKS=0;

-- ========================================
-- 1. USERS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role VARCHAR(50) NOT NULL COMMENT 'admin,kitchen_staff,employee',
    email VARCHAR(150) UNIQUE,
    username VARCHAR(100) UNIQUE,
    password VARCHAR(255) NULL,
    password_hash VARCHAR(255) NULL,
    name VARCHAR(150) NULL,
    phone VARCHAR(20) NULL,
    is_approved TINYINT(1) NOT NULL DEFAULT 1,
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    login_failed_attempts INT NOT NULL DEFAULT 0,
    login_lock_until DATETIME NULL,
    credit_balance DECIMAL(15,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 2. STUDENTS (employee profile) TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    full_name VARCHAR(150) DEFAULT '',
    student_id_no VARCHAR(50) DEFAULT '',
    registration_no VARCHAR(50) DEFAULT '',
    department VARCHAR(150) DEFAULT '',
    hall_name VARCHAR(150) DEFAULT '',
    father_name VARCHAR(150) DEFAULT '',
    mother_name VARCHAR(150) DEFAULT '',
    phone VARCHAR(30) DEFAULT '',
    present_address TEXT,
    permanent_address TEXT,
    dob DATE NULL,
    blood_group VARCHAR(20) DEFAULT '',
    gender VARCHAR(20) DEFAULT '',
    nid_no VARCHAR(50) DEFAULT '',
    birth_certificate_no VARCHAR(50) DEFAULT '',
    photo_path VARCHAR(255) NULL,
    id_card_path VARCHAR(255) NULL,
    wallet_balance DECIMAL(15,2) DEFAULT 0,
    employee_type VARCHAR(50) DEFAULT 'production',
    subsidy_rate DECIMAL(5,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_students_user_id (user_id),
    INDEX idx_students_student_id_no (student_id_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 3. MEAL_ATTENDANCE TABLE (core meal tracking)
-- ========================================
CREATE TABLE IF NOT EXISTS meal_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    meal_date DATE NOT NULL,
    meal_type ENUM('lunch','dinner','both') DEFAULT 'lunch',
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('registered','checked_in','no_show','cancelled') DEFAULT 'registered',
    registration_time DATETIME NULL,
    cancel_time DATETIME NULL,
    check_in_time DATETIME NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_date (user_id, meal_date),
    INDEX idx_status (status),
    INDEX idx_meal_date (meal_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 4. MEAL_REGISTRATION_HISTORY TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS meal_registration_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    meal_date DATE NOT NULL,
    action VARCHAR(50) NOT NULL,
    previous_status VARCHAR(50) NULL,
    new_status VARCHAR(50) NULL,
    reason TEXT NULL,
    meal_type VARCHAR(20) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_date (user_id, meal_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 5. SUPPLIERS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(200) NOT NULL UNIQUE,
    contact_person VARCHAR(150),
    phone VARCHAR(20),
    email VARCHAR(150),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 6. INGREDIENTS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS ingredients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    unit VARCHAR(50) NOT NULL COMMENT 'kg, lít, chiếc, bộ, etc.',
    stock_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
    per_meal_norm DECIMAL(10,4) DEFAULT 0,
    low_stock_threshold DECIMAL(12,2) DEFAULT 0,
    last_unit_price DECIMAL(12,2) DEFAULT 0,
    category ENUM('dry','fresh') DEFAULT 'dry',
    expiry_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    supplier_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    INDEX idx_stock_qty (stock_qty),
    INDEX idx_low_stock_threshold (low_stock_threshold)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 7. DAILY_MENU TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS daily_menu (
    menu_date DATE PRIMARY KEY,
    breakfast TEXT,
    lunch TEXT COMMENT 'Lunch meal items',
    dinner TEXT COMMENT 'Dinner meal items',
    kitchen_notes TEXT,
    approval_status ENUM('draft','pending_approval','approved','rejected') DEFAULT 'draft',
    submitted_by INT NULL,
    submitted_at DATETIME NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    rejection_reason TEXT,
    is_expired TINYINT(1) DEFAULT 0,
    approval_deadline DATETIME NULL,
    admin_note TEXT,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 8. INGREDIENT_RECIPES TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS ingredient_recipes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    menu_date DATE NOT NULL,
    meal_type ENUM('lunch','dinner') NOT NULL,
    ingredient_id INT NOT NULL,
    quantity_needed DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_date) REFERENCES daily_menu(menu_date) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 9. INVENTORY_TRANSACTIONS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS inventory_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ingredient_id INT NOT NULL,
    transaction_type ENUM('in','out','adjustment') NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    unit_price DECIMAL(12,2) DEFAULT 0,
    total_value DECIMAL(15,2) DEFAULT 0,
    reference_type VARCHAR(50),
    reference_id INT,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_transaction_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 10. PURCHASE_ORDERS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS purchase_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(50) UNIQUE,
    supplier_id INT NOT NULL,
    ingredient_id INT NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    unit_price DECIMAL(10,2),
    total_cost DECIMAL(15,2),
    vat_percent DECIMAL(5,2) DEFAULT 10,
    order_status ENUM('pending','confirmed','received','cancelled') DEFAULT 'pending',
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expected_delivery_date DATE,
    received_date DATE,
    received_by INT,
    notes TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
    FOREIGN KEY (ingredient_id) REFERENCES ingredients(id) ON DELETE CASCADE,
    FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_order_status (order_status),
    INDEX idx_order_date (order_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 11. ROLE_PERMISSIONS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role VARCHAR(50) NOT NULL,
    module VARCHAR(100) NOT NULL,
    can_view TINYINT(1) NOT NULL DEFAULT 0,
    can_create TINYINT(1) NOT NULL DEFAULT 0,
    can_edit TINYINT(1) NOT NULL DEFAULT 0,
    can_delete TINYINT(1) NOT NULL DEFAULT 0,
    can_export TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_role_module (role, module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO role_permissions (role, module, can_view, can_create, can_edit, can_delete, can_export)
VALUES ('kitchen_staff', 'menu', 1, 1, 1, 0, 1);

-- ========================================
-- 12. MEAL_COMPLAINTS TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS meal_complaints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    complaint_type VARCHAR(100),
    description TEXT NOT NULL,
    status VARCHAR(50) DEFAULT 'pending',
    response_note TEXT,
    created_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    resolved_date DATETIME,
    FOREIGN KEY (user_id) REFERENCES students(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 13. NOTICES TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS notices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255),
    content TEXT,
    target_role VARCHAR(50) DEFAULT 'all',
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 14. USER_FACE_DATA TABLE
-- ========================================
CREATE TABLE IF NOT EXISTS user_face_data (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    face_encodings LONGTEXT NOT NULL COMMENT 'JSON array of face descriptors',
    sample_images LONGTEXT NULL COMMENT 'JSON array of sample image paths',
    registered_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- 15. USERS INDEX
-- ========================================
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_email ON users(email);

SET FOREIGN_KEY_CHECKS=1;
