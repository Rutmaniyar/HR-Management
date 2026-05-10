INSERT IGNORE INTO departments (name, code, status, created_at, updated_at) VALUES
('People Operations', 'POPS', 'active', NOW(), NOW()),
('Finance', 'FIN', 'active', NOW(), NOW()),
('Customer Success', 'CS', 'active', NOW(), NOW());

INSERT IGNORE INTO branches (name, code, city, country, status, created_at, updated_at) VALUES
('London HQ', 'LDN', 'London', 'United Kingdom', 'active', NOW(), NOW()),
('Remote', 'REM', 'Remote', 'Global', 'active', NOW(), NOW());

INSERT IGNORE INTO designations (name, status, created_at, updated_at) VALUES
('HR Manager', 'active', NOW(), NOW()),
('Payroll Officer', 'active', NOW(), NOW()),
('Customer Success Lead', 'active', NOW(), NOW());

INSERT IGNORE INTO employees
(employee_number, legal_name, work_email, department_id, branch_id, designation_id, employment_type, joining_date, employment_status, onboarding_status, created_at, updated_at)
SELECT 'DEMO001', 'Avery Brooks', 'avery.brooks@example.com', d.id, b.id, des.id, 'Full-time', DATE_SUB(CURDATE(), INTERVAL 420 DAY), 'active', 'complete', NOW(), NOW()
FROM departments d, branches b, designations des
WHERE d.name = 'People Operations' AND b.name = 'London HQ' AND des.name = 'HR Manager'
LIMIT 1;

INSERT IGNORE INTO employees
(employee_number, legal_name, work_email, department_id, branch_id, designation_id, employment_type, joining_date, employment_status, onboarding_status, created_at, updated_at)
SELECT 'DEMO002', 'Mina Patel', 'mina.patel@example.com', d.id, b.id, des.id, 'Full-time', DATE_SUB(CURDATE(), INTERVAL 260 DAY), 'active', 'complete', NOW(), NOW()
FROM departments d, branches b, designations des
WHERE d.name = 'Finance' AND b.name = 'London HQ' AND des.name = 'Payroll Officer'
LIMIT 1;

INSERT IGNORE INTO employees
(employee_number, legal_name, work_email, department_id, branch_id, designation_id, employment_type, manager_id, joining_date, employment_status, onboarding_status, created_at, updated_at)
SELECT 'DEMO003', 'Noah Chen', 'noah.chen@example.com', d.id, b.id, des.id, 'Full-time', m.id, DATE_SUB(CURDATE(), INTERVAL 90 DAY), 'active', 'probation review', NOW(), NOW()
FROM departments d, branches b, designations des, employees m
WHERE d.name = 'Customer Success' AND b.name = 'Remote' AND des.name = 'Customer Success Lead' AND m.employee_number = 'DEMO001'
LIMIT 1;

INSERT IGNORE INTO employee_personal_details (employee_id, birthday, show_birthday, gender, marital_status, created_at, updated_at)
SELECT id, DATE_SUB(CURDATE(), INTERVAL 32 YEAR), 1, 'Not specified', 'Single', NOW(), NOW()
FROM employees WHERE employee_number IN ('DEMO001', 'DEMO002', 'DEMO003');

INSERT IGNORE INTO employee_contact_details (employee_id, personal_email, personal_phone, emergency_contact_name, emergency_contact_phone, emergency_contact_relationship, created_at, updated_at)
SELECT id, REPLACE(work_email, '@example.com', '+personal@example.com'), '+44 7000 000000', 'Emergency Contact', '+44 7000 111111', 'Family', NOW(), NOW()
FROM employees WHERE employee_number IN ('DEMO001', 'DEMO002', 'DEMO003');

INSERT IGNORE INTO employee_payroll_details (employee_id, contract_status, wage, employee_type, contract_type, pay_category, working_hours, work_schedule, pay_frequency, salary_structure, tax_code, created_at, updated_at)
SELECT id, 'active', 4200.00, 'Employee', 'Permanent', 'Salaried', 37.50, 'Mon-Fri', 'monthly', 'Default Monthly Salary', 'DEMO', NOW(), NOW()
FROM employees WHERE employee_number IN ('DEMO001', 'DEMO002', 'DEMO003');

INSERT IGNORE INTO employee_salary_structures (employee_id, base_salary, effective_from, status, created_at, updated_at)
SELECT id, 4200.00, DATE_SUB(CURDATE(), INTERVAL 60 DAY), 'active', NOW(), NOW()
FROM employees WHERE employee_number IN ('DEMO001', 'DEMO002', 'DEMO003');

INSERT IGNORE INTO attendance_records (employee_id, attendance_date, clock_in_at, clock_out_at, total_minutes, late_arrival, early_leaving, created_at, updated_at)
SELECT id, CURDATE(), CONCAT(CURDATE(), ' 09:04:00'), CONCAT(CURDATE(), ' 17:12:00'), 488, 1, 0, NOW(), NOW()
FROM employees WHERE employee_number = 'DEMO003';

INSERT IGNORE INTO leave_allocations (employee_id, leave_type_id, period_start, period_end, allocated_days, used_days, created_at, updated_at)
SELECT e.id, lt.id, DATE_FORMAT(CURDATE(), '%Y-01-01'), DATE_FORMAT(CURDATE(), '%Y-12-31'), lt.annual_days, 2, NOW(), NOW()
FROM employees e, leave_types lt
WHERE e.employee_number IN ('DEMO001', 'DEMO002', 'DEMO003') AND lt.code = 'AL';

INSERT IGNORE INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, manager_id, created_at, updated_at)
SELECT e.id, lt.id, DATE_ADD(CURDATE(), INTERVAL 14 DAY), DATE_ADD(CURDATE(), INTERVAL 16 DAY), 3, 'Demo annual leave request', 'pending_manager', e.manager_id, NOW(), NOW()
FROM employees e, leave_types lt
WHERE e.employee_number = 'DEMO003' AND lt.code = 'AL'
LIMIT 1;

INSERT IGNORE INTO expense_claims (employee_id, claim_number, title, claim_date, currency, total_amount, status, submitted_at, reimbursement_status, created_at, updated_at)
SELECT id, 'EXP-DEMO-001', 'Client travel', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'GBP', 86.40, 'submitted', NOW(), 'not_ready', NOW(), NOW()
FROM employees WHERE employee_number = 'DEMO003';

INSERT IGNORE INTO expense_claim_items (expense_claim_id, category, description, expense_date, amount, created_at, updated_at)
SELECT id, 'Travel', 'Train fare to client visit', claim_date, total_amount, NOW(), NOW()
FROM expense_claims WHERE claim_number = 'EXP-DEMO-001';

INSERT IGNORE INTO performance_goals (employee_id, title, description, metric, target_value, due_date, status, progress_percent, created_at, updated_at)
SELECT id, 'Improve onboarding response time', 'Reduce average first response time for new hires.', 'Hours', '4', DATE_ADD(CURDATE(), INTERVAL 45 DAY), 'active', 35, NOW(), NOW()
FROM employees WHERE employee_number = 'DEMO001';

INSERT IGNORE INTO appraisal_cycles (name, start_date, end_date, status, created_at, updated_at)
VALUES ('Demo Mid-Year Review', DATE_FORMAT(CURDATE(), '%Y-06-01'), DATE_FORMAT(CURDATE(), '%Y-06-30'), 'open', NOW(), NOW());

INSERT IGNORE INTO payroll_periods (name, start_date, end_date, pay_date, status, created_at, updated_at)
VALUES ('Demo Current Month', DATE_FORMAT(CURDATE(), '%Y-%m-01'), LAST_DAY(CURDATE()), LAST_DAY(CURDATE()), 'open', NOW(), NOW());
