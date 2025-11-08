<?php
require_once 'config.php';

// Add salary_id column to income_expense table if it doesn't exist
try {
    $conn->query("ALTER TABLE income_expense ADD COLUMN salary_id INT NULL AFTER user_id");
    $conn->query("ALTER TABLE income_expense ADD FOREIGN KEY (salary_id) REFERENCES salary(id) ON DELETE SET NULL");
    echo "Column salary_id added successfully to income_expense table.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
