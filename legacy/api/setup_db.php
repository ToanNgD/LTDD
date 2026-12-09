<?php
require_once 'config.php';

// Create kitchen_ingredients table
$stmt = $conn->prepare("CREATE TABLE IF NOT EXISTS kitchen_ingredients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(100) NOT NULL,
    unit VARCHAR(50) NOT NULL,
    quantity DECIMAL(10, 2) NOT NULL,
    unit_price DECIMAL(15, 0) NOT NULL,
    date_added DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$stmt->execute();

// Create suppliers table
$stmt = $conn->prepare("CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL UNIQUE,
    contact_person VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(255),
    address TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$stmt->execute();

// Create meal_complaints table if not exists
$stmt = $conn->prepare("CREATE TABLE IF NOT EXISTS meal_complaints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    complaint_type VARCHAR(100),
    description TEXT NOT NULL,
    status VARCHAR(50) DEFAULT 'pending',
    response_note TEXT,
    created_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    resolved_date DATETIME,
    FOREIGN KEY (user_id) REFERENCES students(user_id)
)");
$stmt->execute();

// Create complaint_files table if not exists
$stmt = $conn->prepare("CREATE TABLE IF NOT EXISTS complaint_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES meal_complaints(id)
)");
$stmt->execute();

// Ensure role_permissions table exists with correct defaults for kitchen_staff
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS role_permissions (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // kitchen_staff must be able to view, create, and edit menus (their core function).
    // Use INSERT IGNORE so existing rows set by admin for other fields are preserved;
    // then explicitly restore the three must-have flags.
    $conn->exec("INSERT IGNORE INTO role_permissions (role, module, can_view, can_create, can_edit, can_delete, can_export)
                 VALUES ('kitchen_staff', 'menu', 1, 1, 1, 0, 1)");
    $conn->exec("UPDATE role_permissions
                 SET can_view = 1, can_create = 1, can_edit = 1
                 WHERE role = 'kitchen_staff' AND module = 'menu'");
} catch (Exception $ignored) {}

echo json_encode(['status' => 'success', 'message' => 'Database tables created successfully']);
?>
