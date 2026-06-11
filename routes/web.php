<?php

use App\Controllers\AttendanceController;
use App\Controllers\AuthController;
use App\Controllers\BrandingController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentController;
use App\Controllers\EmployeeController;
use App\Controllers\ExpenseController;
use App\Controllers\LeaveController;
use App\Controllers\NotificationController;
use App\Controllers\PayrollController;
use App\Controllers\PerformanceController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;

$router->get('/', [DashboardController::class, 'index'], ['auth' => true]);
$router->get('/dashboard', [DashboardController::class, 'index'], ['auth' => true]);
$router->get('/branding/{type}', [BrandingController::class, 'show']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth' => true]);
$router->get('/profile', [AuthController::class, 'profile'], ['auth' => true]);
$router->post('/profile', [AuthController::class, 'updateProfile'], ['auth' => true]);
$router->post('/profile/password', [AuthController::class, 'changePassword'], ['auth' => true]);
$router->get('/password/forgot', [AuthController::class, 'forgot']);
$router->post('/password/forgot', [AuthController::class, 'sendReset']);
$router->get('/password/reset', [AuthController::class, 'reset']);
$router->post('/password/reset', [AuthController::class, 'performReset']);

$router->get('/employees', [EmployeeController::class, 'index'], ['auth' => true, 'permission' => 'view_employees']);
$router->post('/employees', [EmployeeController::class, 'store'], ['auth' => true, 'permission' => 'manage_employees']);
$router->get('/employees/{id}', [EmployeeController::class, 'show'], ['auth' => true, 'permission' => 'view_employees']);
$router->post('/employees/{id}/work', [EmployeeController::class, 'updateWork'], ['auth' => true, 'permission' => 'manage_employees']);
$router->post('/employees/{id}/personal', [EmployeeController::class, 'updatePersonal'], ['auth' => true, 'permission' => 'manage_employees']);
$router->post('/employees/{id}/payroll', [EmployeeController::class, 'updatePayroll'], ['auth' => true, 'permission' => 'manage_payroll']);
$router->post('/employees/{id}/settings', [EmployeeController::class, 'updateSettings'], ['auth' => true, 'permission' => 'manage_users']);
$router->get('/self-service', [EmployeeController::class, 'selfService'], ['auth' => true]);
$router->post('/self-service/personal', [EmployeeController::class, 'updateOwnPersonal'], ['auth' => true]);

$router->get('/attendance', [AttendanceController::class, 'index'], ['auth' => true, 'permission' => 'view_attendance']);
$router->post('/attendance/clock-in', [AttendanceController::class, 'clockIn'], ['auth' => true, 'permission' => 'clock_attendance']);
$router->post('/attendance/clock-out', [AttendanceController::class, 'clockOut'], ['auth' => true, 'permission' => 'clock_attendance']);
$router->post('/attendance/correct', [AttendanceController::class, 'correct'], ['auth' => true, 'permission' => 'correct_attendance']);
$router->get('/attendance/export', [AttendanceController::class, 'export'], ['auth' => true, 'permission' => 'view_attendance']);

$router->get('/documents', [DocumentController::class, 'index'], ['auth' => true, 'permission' => 'view_documents']);
$router->post('/documents', [DocumentController::class, 'store'], ['auth' => true, 'permission' => 'upload_documents']);
$router->get('/documents/download', [DocumentController::class, 'download'], ['auth' => true, 'permission' => 'view_documents']);
$router->post('/documents/delete', [DocumentController::class, 'delete'], ['auth' => true, 'permission' => 'manage_documents']);

$router->get('/notifications', [NotificationController::class, 'index'], ['auth' => true]);
$router->post('/notifications/resolve', [NotificationController::class, 'resolve'], ['auth' => true]);

$router->get('/leave', [LeaveController::class, 'index'], ['auth' => true, 'permission' => 'request_leave']);
$router->post('/leave/request', [LeaveController::class, 'request'], ['auth' => true, 'permission' => 'request_leave']);
$router->post('/leave/approve', [LeaveController::class, 'approve'], ['auth' => true, 'permission' => 'approve_leave']);

$router->get('/expenses', [ExpenseController::class, 'index'], ['auth' => true, 'permission' => 'request_expenses']);
$router->post('/expenses', [ExpenseController::class, 'store'], ['auth' => true, 'permission' => 'request_expenses']);
$router->post('/expenses/approve', [ExpenseController::class, 'approve'], ['auth' => true, 'permission' => 'approve_expenses']);

$router->get('/performance', [PerformanceController::class, 'index'], ['auth' => true, 'permission' => 'self_appraisal']);
$router->post('/performance/goals', [PerformanceController::class, 'storeGoal'], ['auth' => true, 'permission' => 'manage_performance']);
$router->post('/performance/cycles', [PerformanceController::class, 'storeCycle'], ['auth' => true, 'permission' => 'manage_performance']);
$router->post('/performance/appraisals', [PerformanceController::class, 'storeAppraisal'], ['auth' => true, 'permission' => 'self_appraisal']);

$router->get('/payroll', [PayrollController::class, 'index'], ['auth' => true, 'permission' => 'manage_payroll']);
$router->post('/payroll/periods', [PayrollController::class, 'storePeriod'], ['auth' => true, 'permission' => 'manage_payroll']);
$router->post('/payroll/run', [PayrollController::class, 'run'], ['auth' => true, 'permission' => 'manage_payroll']);
$router->get('/payroll/payslip/{id}', [PayrollController::class, 'payslip'], ['auth' => true, 'permission' => 'view_payslips']);

$router->get('/reports', [ReportController::class, 'index'], ['auth' => true, 'permission' => 'view_reports']);
$router->get('/reports/export', [ReportController::class, 'export'], ['auth' => true, 'permission' => 'view_reports']);

$router->get('/settings', [SettingsController::class, 'index'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/company', [SettingsController::class, 'saveCompany'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/master-data', [SettingsController::class, 'saveMasterData'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/notifications', [SettingsController::class, 'saveNotifications'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/theme', [SettingsController::class, 'saveTheme'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/smtp', [SettingsController::class, 'saveSmtp'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/update/check', [SettingsController::class, 'checkSoftwareUpdate'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/update/apply', [SettingsController::class, 'applySoftwareUpdate'], ['auth' => true, 'permission' => 'manage_settings']);
