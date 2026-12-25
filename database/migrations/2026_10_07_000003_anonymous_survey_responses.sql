CREATE TABLE IF NOT EXISTS survey_participations (
    survey_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (survey_id, employee_id),
    CONSTRAINT fk_survey_participations_survey FOREIGN KEY (survey_id) REFERENCES surveys(id) ON DELETE CASCADE,
    CONSTRAINT fk_survey_participations_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO survey_participations (survey_id, employee_id)
SELECT sr.survey_id, sr.employee_id
FROM survey_responses sr INNER JOIN surveys s ON s.id = sr.survey_id
WHERE s.anonymous = 1 AND sr.employee_id IS NOT NULL;

DELETE al FROM activity_logs al INNER JOIN surveys s ON s.id = CAST(al.new_value AS UNSIGNED)
WHERE al.action_type = 'survey_responded' AND s.anonymous = 1;

ALTER TABLE survey_responses MODIFY employee_id INT UNSIGNED NULL;

UPDATE survey_responses sr INNER JOIN surveys s ON s.id = sr.survey_id
SET sr.employee_id = NULL, sr.created_at = NULL
WHERE s.anonymous = 1;
