ALTER TABLE document_expiry_notifications ADD COLUMN expiry_snapshot DATE NULL;

UPDATE document_expiry_notifications n JOIN employee_documents d ON d.id=n.employee_document_id SET n.expiry_snapshot=d.expiry_date;

CREATE TABLE IF NOT EXISTS reminder_deliveries (
 reminder_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 next_try DATETIME NOT NULL,
 sent_at DATETIME NULL,
 PRIMARY KEY (reminder_id,user_id),
 KEY reminder_retry (sent_at,next_try),
 FOREIGN KEY (reminder_id) REFERENCES document_expiry_notifications(id) ON DELETE CASCADE,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS job_status (
 job VARCHAR(80) PRIMARY KEY,
 started_at DATETIME NOT NULL,
 completed_at DATETIME NULL,
 failed_at DATETIME NULL
) ENGINE=InnoDB;
