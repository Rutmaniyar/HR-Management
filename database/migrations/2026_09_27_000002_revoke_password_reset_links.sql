-- Existing links predate account/email-change invalidation; expire them during upgrade.
UPDATE password_resets SET used_at = NOW() WHERE used_at IS NULL;
