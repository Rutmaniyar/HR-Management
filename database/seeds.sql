INSERT IGNORE INTO roles (name, slug, description, is_system) VALUES
('Company Admin', 'company_admin', 'Full system administration access', 1),
('HR Manager', 'hr_manager', 'Human resources administration access', 1),
('Payroll Officer', 'payroll_officer', 'Payroll processing access', 1),
('Manager / Supervisor', 'manager', 'Team approval and reporting access', 1),
('Employee', 'employee', 'Employee self-service access', 1);

INSERT IGNORE INTO permissions (name, slug, module) VALUES
('Manage Users', 'manage_users', 'auth'),
('Manage Settings', 'manage_settings', 'settings'),
('Manage Employees', 'manage_employees', 'employees'),
('View Employees', 'view_employees', 'employees'),
('View Own Profile', 'view_own_profile', 'employees'),
('View Attendance', 'view_attendance', 'attendance'),
('Clock Attendance', 'clock_attendance', 'attendance'),
('Correct Attendance', 'correct_attendance', 'attendance'),
('Manage Documents', 'manage_documents', 'documents'),
('Upload Documents', 'upload_documents', 'documents'),
('View Documents', 'view_documents', 'documents'),
('Manage Leave', 'manage_leave', 'leave'),
('Request Leave', 'request_leave', 'leave'),
('Approve Leave', 'approve_leave', 'leave'),
('Manage Expenses', 'manage_expenses', 'expenses'),
('Request Expenses', 'request_expenses', 'expenses'),
('Approve Expenses', 'approve_expenses', 'expenses'),
('Manage Performance', 'manage_performance', 'performance'),
('Self Appraisal', 'self_appraisal', 'performance'),
('Manage Payroll', 'manage_payroll', 'payroll'),
('View Payslips', 'view_payslips', 'payroll'),
('View Reports', 'view_reports', 'reports'),
('Manage Notifications', 'manage_notifications', 'notifications'),
('View Activity Logs', 'view_activity_logs', 'activity');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'company_admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'hr_manager'
AND p.slug IN ('manage_employees','view_employees','view_own_profile','view_attendance','correct_attendance','manage_documents','upload_documents','view_documents','manage_leave','request_leave','approve_leave','manage_expenses','request_expenses','approve_expenses','manage_performance','self_appraisal','view_reports','manage_notifications','view_activity_logs');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'payroll_officer'
AND p.slug IN ('view_employees','view_own_profile','view_attendance','view_documents','manage_payroll','view_payslips','view_reports','view_activity_logs');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'manager'
AND p.slug IN ('view_employees','view_own_profile','view_attendance','clock_attendance','upload_documents','view_documents','request_leave','approve_leave','request_expenses','approve_expenses','self_appraisal');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug = 'employee'
AND p.slug IN ('view_own_profile','clock_attendance','view_attendance','upload_documents','view_documents','request_leave','request_expenses','self_appraisal','view_payslips');

INSERT IGNORE INTO designations (name, description, status) VALUES
('Managing Director', 'Provides executive leadership and business direction', 'active'),
('General Manager', 'Oversees business operations and organisational performance', 'active'),
('Operations Manager', 'Manages day-to-day business operations', 'active'),
('Department Manager', 'Leads a business department and its employees', 'active'),
('Team Leader', 'Supervises a team and coordinates daily work', 'active'),
('Administrator', 'Provides general administrative support', 'active'),
('Senior Employee', 'Experienced employee with advanced responsibilities', 'active'),
('Employee', 'General employee designation', 'active'),
('Assistant', 'Supports a team, department, or manager', 'active'),
('Intern', 'Temporary learning and development placement', 'active');

INSERT IGNORE INTO document_types (name, slug, requires_expiry, is_sensitive) VALUES
('ID Card', 'id_card', 1, 1),
('Driving License', 'driving_license', 1, 1),
('Passport', 'passport', 1, 1),
('Visa', 'visa', 1, 1),
('Work Permit', 'work_permit', 1, 1),
('Resume/CV', 'resume_cv', 0, 0),
('Certificates', 'certificates', 0, 0),
('Contract', 'contract', 1, 1),
('Proof of Address', 'proof_of_address', 1, 1),
('Bank Document', 'bank_document', 0, 1),
('Tax Document', 'tax_document', 0, 1),
('Other', 'other', 0, 1);

INSERT IGNORE INTO notification_settings (setting_key, setting_value, description) VALUES
('document_expiry_intervals', '90,60,30,7,0', 'Comma-separated reminder days before document expiry'),
('document_expiry_repeat_after', '7', 'Days between repeat reminders after expiry'),
('email_document_expiry', '1', 'Send document expiry reminders by email');

INSERT IGNORE INTO system_settings (setting_key, setting_value, setting_type, is_public) VALUES
('workday_start', '09:00', 'time', 0),
('workday_end', '17:00', 'time', 0),
('attendance_geolocation', 'optional', 'string', 0),
('default_currency', 'GBP', 'string', 1),
('date_format', 'Y-m-d', 'string', 1),
('theme_accent', 'blue', 'string', 1),
('theme_density', 'comfortable', 'string', 1),
('public_url', '', 'string', 0);

INSERT IGNORE INTO feature_settings (feature_key, enabled) VALUES
('people', 1),
('self_service', 1),
('attendance', 1),
('leave', 1),
('documents', 1),
('expenses', 1),
('performance', 1),
('payroll', 1),
('reports', 1),
('workflows', 1),
('surveys', 1),
('scheduling', 1),
('safety', 1),
('learning', 1),
('recruitment', 1),
('integrations', 1),
('api', 1),
('activity_logs', 1),
('xero', 0),
('ai_receipts', 0);

INSERT IGNORE INTO leave_types (name, code, paid, annual_days) VALUES
('Annual Leave', 'AL', 1, 20),
('Sick Leave', 'SL', 1, 10),
('Unpaid Leave', 'UL', 0, 0),
('Parental Leave', 'PL', 1, 0);

INSERT IGNORE INTO salary_components (name, type, calculation_type, default_amount, taxable) VALUES
('Base Salary', 'earning', 'fixed', 0, 1),
('Allowance', 'earning', 'fixed', 0, 1),
('Bonus', 'earning', 'fixed', 0, 1),
('Tax', 'deduction', 'fixed', 0, 0),
('Pension', 'deduction', 'fixed', 0, 0),
('Other Deduction', 'deduction', 'fixed', 0, 0);

INSERT IGNORE INTO salary_structures (name, pay_frequency, currency, status)
VALUES ('Default Monthly Salary', 'monthly', 'GBP', 'active');
