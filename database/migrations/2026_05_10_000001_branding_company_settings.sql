-- Add configurable branding settings for existing installations.

SET @column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'company_settings'
      AND COLUMN_NAME = 'favicon_path'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE company_settings ADD COLUMN favicon_path VARCHAR(255) NULL AFTER logo_path',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE company_settings
SET payroll_tax_mode = CASE
    WHEN payroll_tax_mode = 'Manual' THEN 'manual'
    WHEN payroll_tax_mode = 'UK PAYE' THEN 'uk_paye'
    WHEN payroll_tax_mode = 'UK CIS' THEN 'uk_cis'
    ELSE payroll_tax_mode
END
WHERE payroll_tax_mode IN ('Manual', 'UK PAYE', 'UK CIS');

SET @column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'company_settings'
      AND COLUMN_NAME = 'show_company_name_login'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE company_settings ADD COLUMN show_company_name_login TINYINT(1) NOT NULL DEFAULT 1 AFTER favicon_path',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'company_settings'
      AND COLUMN_NAME = 'show_company_name_app'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE company_settings ADD COLUMN show_company_name_app TINYINT(1) NOT NULL DEFAULT 1 AFTER show_company_name_login',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
