CREATE TABLE IF NOT EXISTS account_factors (
    user_id INT UNSIGNED PRIMARY KEY,
    secret_ciphertext TEXT NOT NULL,
    recovery_hashes TEXT NOT NULL,
    last_step BIGINT UNSIGNED NOT NULL,
    enabled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_account_factor_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
