-- Add a practical starter designation catalogue for existing installations.

INSERT IGNORE INTO designations (name, description, status, created_at, updated_at) VALUES
('HR Manager', 'Leads human resources and people operations', 'active', NOW(), NOW()),
('HR Officer', 'Supports recruitment, employee records, and HR operations', 'active', NOW(), NOW()),
('Managing Director', 'Provides executive leadership and business direction', 'active', NOW(), NOW()),
('Operations Manager', 'Manages day-to-day business operations', 'active', NOW(), NOW()),
('Finance Manager', 'Manages finance, budgeting, and financial reporting', 'active', NOW(), NOW()),
('Payroll Officer', 'Processes payroll and maintains payroll records', 'active', NOW(), NOW()),
('Department Manager', 'Leads a business department and its employees', 'active', NOW(), NOW()),
('Team Leader', 'Supervises a team and coordinates daily work', 'active', NOW(), NOW()),
('Employee', 'General employee designation', 'active', NOW(), NOW()),
('Intern', 'Temporary learning and development placement', 'active', NOW(), NOW());

UPDATE employees e
INNER JOIN user_roles ur ON ur.user_id = e.user_id
INNER JOIN roles r ON r.id = ur.role_id AND r.slug = 'company_admin'
INNER JOIN designations d ON d.name = 'HR Manager'
SET e.designation_id = d.id,
    e.updated_at = NOW()
WHERE e.designation_id IS NULL;
