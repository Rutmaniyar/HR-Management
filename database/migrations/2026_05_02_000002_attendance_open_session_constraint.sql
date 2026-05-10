-- Enforce one active, non-missing open attendance session per employee.

UPDATE attendance_records older
INNER JOIN attendance_records newer
    ON newer.employee_id = older.employee_id
   AND newer.id > older.id
   AND newer.clock_out_at IS NULL
   AND newer.missing_checkout = 0
   AND newer.deleted_at IS NULL
SET older.missing_checkout = 1,
    older.updated_at = NOW()
WHERE older.clock_out_at IS NULL
  AND older.missing_checkout = 0
  AND older.deleted_at IS NULL;

SET @column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance_records'
      AND COLUMN_NAME = 'open_session_key'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE attendance_records ADD COLUMN open_session_key TINYINT(1) GENERATED ALWAYS AS (CASE WHEN clock_out_at IS NULL AND missing_checkout = 0 AND deleted_at IS NULL THEN 1 ELSE NULL END) STORED AFTER deleted_at',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance_records'
      AND INDEX_NAME = 'uq_attendance_one_open_session'
);

SET @sql := IF(
    @index_exists = 0,
    'ALTER TABLE attendance_records ADD UNIQUE KEY uq_attendance_one_open_session (employee_id, open_session_key)',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'attendance_records'
      AND INDEX_NAME = 'idx_attendance_active_open'
);

SET @sql := IF(
    @index_exists = 0,
    'ALTER TABLE attendance_records ADD INDEX idx_attendance_active_open (employee_id, clock_out_at, missing_checkout, deleted_at)',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
