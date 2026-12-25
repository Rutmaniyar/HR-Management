-- HR managers can open the expenses screen they are already allowed to manage.

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
INNER JOIN permissions p ON p.slug = 'request_expenses'
WHERE r.slug = 'hr_manager';
