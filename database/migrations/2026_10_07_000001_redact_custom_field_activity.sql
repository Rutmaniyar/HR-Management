UPDATE activity_logs
SET old_value = NULL, new_value = NULL
WHERE action_type = 'custom_field_updated';
