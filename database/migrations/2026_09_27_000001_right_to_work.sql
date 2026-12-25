CREATE TABLE IF NOT EXISTS rtw_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    provider_name VARCHAR(80) NOT NULL DEFAULT 'UK RTW Checker',
    api_base_url VARCHAR(255) NOT NULL DEFAULT 'https://app.ukrtwchecker.co.uk',
    api_key_encrypted TEXT NULL,
    app_base_url VARCHAR(255) NULL,
    monthly_limit SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    external_used_month CHAR(7) NULL,
    external_used_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_worker_at DATETIME NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO rtw_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS rtw_monthly_usage (
    usage_month CHAR(7) PRIMARY KEY,
    reserved_checks SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rtw_checks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    check_type ENUM('rtw','immigration','manual') NOT NULL,
    status ENUM('queued','processing','accepted','rejected','not_found','expired','needs_attention','manual_recorded','superseded') NOT NULL DEFAULT 'queued',
    forename VARCHAR(120) NULL,
    surname VARCHAR(120) NULL,
    share_code_encrypted TEXT NULL,
    code_issued_on DATE NULL,
    code_expires_on DATE NULL,
    checker_job_title VARCHAR(120) NULL,
    check_reason VARCHAR(80) NULL,
    check_reason_other VARCHAR(190) NULL,
    provider_name VARCHAR(80) NULL,
    provider_outcome VARCHAR(60) NULL,
    reference_number VARCHAR(120) NULL,
    result_name VARCHAR(190) NULL,
    permission_expires_on DATE NULL,
    checked_at DATETIME NULL,
    pdf_path VARCHAR(255) NULL,
    pdf_sha256 CHAR(64) NULL,
    evidence_document_id INT UNSIGNED NULL,
    error_summary VARCHAR(255) NULL,
    quota_month CHAR(7) NULL,
    submitted_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rtw_check_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_rtw_check_document FOREIGN KEY (evidence_document_id) REFERENCES employee_documents(id) ON DELETE SET NULL,
    CONSTRAINT fk_rtw_check_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_rtw_check_queue (status, code_expires_on, created_at),
    INDEX idx_rtw_check_employee (employee_id, check_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rtw_reminders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    attempted_at DATETIME NOT NULL,
    sent_at DATETIME NULL,
    email_status ENUM('sent','failed','no_address','no_login') NOT NULL,
    CONSTRAINT fk_rtw_reminder_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    INDEX idx_rtw_reminder_employee (employee_id, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO document_types (name, slug, requires_expiry, is_sensitive, max_size_mb, allowed_mimes, status, created_at, updated_at)
VALUES ('Right to work evidence', 'right-to-work-evidence', 0, 1, 10, 'application/pdf,image/jpeg,image/png,image/webp', 'active', NOW(), NOW());
