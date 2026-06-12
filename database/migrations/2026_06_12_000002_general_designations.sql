-- Add general starter designations for existing installations.

INSERT IGNORE INTO designations (name, description, status, created_at, updated_at) VALUES
('Managing Director', 'Provides executive leadership and business direction', 'active', NOW(), NOW()),
('General Manager', 'Oversees business operations and organisational performance', 'active', NOW(), NOW()),
('Operations Manager', 'Manages day-to-day business operations', 'active', NOW(), NOW()),
('Department Manager', 'Leads a business department and its employees', 'active', NOW(), NOW()),
('Team Leader', 'Supervises a team and coordinates daily work', 'active', NOW(), NOW()),
('Administrator', 'Provides general administrative support', 'active', NOW(), NOW()),
('Senior Employee', 'Experienced employee with advanced responsibilities', 'active', NOW(), NOW()),
('Employee', 'General employee designation', 'active', NOW(), NOW()),
('Assistant', 'Supports a team, department, or manager', 'active', NOW(), NOW()),
('Intern', 'Temporary learning and development placement', 'active', NOW(), NOW());
