CREATE TABLE IF NOT EXISTS work_projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    code VARCHAR(80) NULL UNIQUE,
    department_id INT UNSIGNED NULL,
    budget_hours DECIMAL(10,2) NULL,
    starts_on DATE NULL,
    ends_on DATE NULL,
    status ENUM('active','completed','archived') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_work_projects_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    CONSTRAINT fk_work_projects_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_work_projects_status (status, ends_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @column_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'time_entries' AND COLUMN_NAME = 'work_project_id'
);
SET @sql := IF(@column_exists = 0, 'ALTER TABLE time_entries ADD COLUMN work_project_id INT UNSIGNED NULL AFTER employee_id', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'time_entries' AND INDEX_NAME = 'idx_time_entries_project'
);
SET @sql := IF(@index_exists = 0, 'ALTER TABLE time_entries ADD INDEX idx_time_entries_project (work_project_id, work_date)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @constraint_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'time_entries' AND CONSTRAINT_NAME = 'fk_time_entries_project'
);
SET @sql := IF(@constraint_exists = 0, 'ALTER TABLE time_entries ADD CONSTRAINT fk_time_entries_project FOREIGN KEY (work_project_id) REFERENCES work_projects(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'leave_types' AND COLUMN_NAME = 'auto_approve_max_days'
);
SET @sql := IF(@column_exists = 0, 'ALTER TABLE leave_types ADD COLUMN auto_approve_max_days DECIMAL(6,2) NULL AFTER requires_attachment', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists := (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'leave_types' AND COLUMN_NAME = 'auto_approve_annual_limit'
);
SET @sql := IF(@column_exists = 0, 'ALTER TABLE leave_types ADD COLUMN auto_approve_annual_limit DECIMAL(6,2) NULL AFTER auto_approve_max_days', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
