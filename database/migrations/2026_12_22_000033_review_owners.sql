ALTER TABLE sickness_records
    ADD COLUMN review_owner INT UNSIGNED NULL,
    ADD COLUMN review_due DATE NULL,
    ADD CONSTRAINT fk_sickness_review_owner FOREIGN KEY (review_owner) REFERENCES users(id) ON DELETE SET NULL;

UPDATE sickness_records SET review_owner = recorded_by, review_due = DATE_ADD(end_date, INTERVAL 1 DAY) WHERE return_to_work_completed = 0;

ALTER TABLE employee_custom_field_values
    ADD COLUMN review_owner INT UNSIGNED NULL,
    ADD COLUMN review_due DATE NULL,
    ADD CONSTRAINT fk_field_review_owner FOREIGN KEY (review_owner) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE safety_events
    ADD COLUMN followup_owner INT UNSIGNED NULL,
    ADD COLUMN followup_due DATE NULL,
    ADD CONSTRAINT fk_event_followup_owner FOREIGN KEY (followup_owner) REFERENCES employees(id) ON DELETE SET NULL;

UPDATE safety_events SET followup_due = DATE(occurred_at) WHERE status <> 'closed';

ALTER TABLE safety_certifications
    ADD COLUMN renewal_owner INT UNSIGNED NULL,
    ADD COLUMN review_completed_at TIMESTAMP NULL,
    ADD CONSTRAINT fk_certification_renewal_owner FOREIGN KEY (renewal_owner) REFERENCES employees(id) ON DELETE SET NULL;
