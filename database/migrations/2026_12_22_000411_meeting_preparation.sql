CREATE TABLE IF NOT EXISTS meeting_preparation (
    meeting_id INT UNSIGNED NOT NULL PRIMARY KEY,
    author_id INT UNSIGNED NOT NULL,
    encrypted_note MEDIUMTEXT NOT NULL,
    CONSTRAINT fk_meeting_prep_meeting FOREIGN KEY (meeting_id) REFERENCES one_to_ones(id) ON DELETE CASCADE,
    CONSTRAINT fk_meeting_prep_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
