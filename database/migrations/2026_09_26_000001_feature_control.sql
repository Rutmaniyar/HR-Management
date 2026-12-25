CREATE TABLE IF NOT EXISTS feature_settings (
    feature_key VARCHAR(80) PRIMARY KEY,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_feature_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO feature_settings (feature_key, enabled) VALUES
('people', 1),
('self_service', 1),
('attendance', 1),
('leave', 1),
('documents', 1),
('expenses', 1),
('performance', 1),
('payroll', 1),
('reports', 1),
('workflows', 1),
('surveys', 1),
('scheduling', 1),
('safety', 1),
('learning', 1),
('recruitment', 1),
('integrations', 1),
('api', 1),
('xero', 0),
('ai_receipts', 0);
