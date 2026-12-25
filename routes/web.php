<?php

use App\Controllers\AttendanceController;
use App\Controllers\AuthController;
use App\Controllers\BrandingController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentController;
use App\Controllers\EngagementController;
use App\Controllers\EmployeeController;
use App\Controllers\ExpenseController;
use App\Controllers\IntegrationController;
use App\Controllers\ApiController;
use App\Controllers\LearningController;
use App\Controllers\LeaveController;
use App\Controllers\NotificationController;
use App\Controllers\PayrollController;
use App\Controllers\PeopleOperationsController;
use App\Controllers\PerformanceController;
use App\Controllers\RecruitmentController;
use App\Controllers\ReportController;
use App\Controllers\RtwController;
use App\Controllers\SafetyController;
use App\Controllers\SchedulingController;
use App\Controllers\SettingsController;

$router->get('/', [DashboardController::class, 'index'], ['auth' => true]);
$router->get('/dashboard', [DashboardController::class, 'index'], ['auth' => true]);
$router->get('/branding/{type}', [BrandingController::class, 'show']);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/login/verify', [AuthController::class, 'verifyLogin']);
$router->post('/login/verify', [AuthController::class, 'verifyLogin']);
$router->post('/profile/security', [AuthController::class, 'security'], ['auth' => true]);
$router->post('/logout', [AuthController::class, 'logout'], ['auth' => true]);
$router->get('/profile', [AuthController::class, 'profile'], ['auth' => true]);
$router->post('/profile', [AuthController::class, 'updateProfile'], ['auth' => true]);
$router->post('/profile/password', [AuthController::class, 'changePassword'], ['auth' => true]);
$router->get('/password/forgot', [AuthController::class, 'forgot']);
$router->post('/password/forgot', [AuthController::class, 'sendReset']);
$router->get('/password/reset', [AuthController::class, 'reset']);
$router->post('/password/reset', [AuthController::class, 'performReset']);

$router->get('/employees', [EmployeeController::class, 'index'], ['auth' => true, 'permission' => 'view_employees', 'feature' => 'people']);
$router->post('/employees', [EmployeeController::class, 'store'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'people']);
$router->get('/employees/{id}', [EmployeeController::class, 'show'], ['auth' => true, 'permission' => 'view_employees', 'feature' => 'people']);
$router->post('/employees/{id}/work', [EmployeeController::class, 'updateWork'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'people']);
$router->post('/employees/{id}/personal', [EmployeeController::class, 'updatePersonal'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'people']);
$router->post('/employees/{id}/payroll', [EmployeeController::class, 'updatePayroll'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->post('/employees/{id}/settings', [EmployeeController::class, 'updateSettings'], ['auth' => true, 'permission' => 'manage_users', 'feature' => 'people']);
$router->get('/self-service', [EmployeeController::class, 'selfService'], ['auth' => true, 'feature' => 'self_service']);
$router->post('/self-service/personal', [EmployeeController::class, 'updateOwnPersonal'], ['auth' => true, 'feature' => 'self_service']);

$router->get('/right-to-work', [RtwController::class, 'index'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'rtw']);
$router->post('/right-to-work/settings', [RtwController::class, 'saveSettings'], ['auth' => true, 'permission' => 'manage_settings', 'feature' => 'rtw_automated']);
$router->post('/right-to-work/submit', [RtwController::class, 'submit'], ['auth' => true, 'feature' => 'rtw_automated']);
$router->post('/right-to-work/manual', [RtwController::class, 'recordManual'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'rtw']);
$router->post('/right-to-work/send-requests', [RtwController::class, 'sendRequests'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'rtw_automated']);
$router->post('/right-to-work/retry', [RtwController::class, 'retry'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'rtw_automated']);
$router->get('/right-to-work/pdf/{id}', [RtwController::class, 'download'], ['auth' => true, 'feature' => 'rtw']);

$router->get('/attendance', [AttendanceController::class, 'index'], ['auth' => true, 'permission' => 'view_attendance', 'feature' => 'attendance']);
$router->post('/attendance/clock-in', [AttendanceController::class, 'clockIn'], ['auth' => true, 'permission' => 'clock_attendance', 'feature' => 'attendance']);
$router->post('/attendance/clock-out', [AttendanceController::class, 'clockOut'], ['auth' => true, 'permission' => 'clock_attendance', 'feature' => 'attendance']);
$router->post('/attendance/correct', [AttendanceController::class, 'correct'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'attendance']);
$router->post('/attendance/manual', [AttendanceController::class, 'manual'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'attendance']);
$router->get('/attendance/export', [AttendanceController::class, 'export'], ['auth' => true, 'permission' => 'view_attendance', 'feature' => 'attendance']);

$router->get('/documents', [DocumentController::class, 'index'], ['auth' => true, 'permission' => 'view_documents', 'feature' => 'documents']);
$router->post('/documents', [DocumentController::class, 'store'], ['auth' => true, 'permission' => 'upload_documents', 'feature' => 'documents']);
$router->get('/documents/download', [DocumentController::class, 'download'], ['auth' => true, 'permission' => 'view_documents', 'feature' => 'documents']);
$router->post('/documents/delete', [DocumentController::class, 'delete'], ['auth' => true, 'permission' => 'manage_documents', 'feature' => 'documents']);
$router->post('/documents/company', [DocumentController::class, 'storeCompany'], ['auth' => true, 'permission' => 'manage_documents', 'feature' => 'documents']);
$router->get('/documents/company/download', [DocumentController::class, 'downloadCompany'], ['auth' => true, 'permission' => 'view_documents', 'feature' => 'documents']);
$router->post('/documents/company/acknowledge', [DocumentController::class, 'acknowledgeCompany'], ['auth' => true, 'permission' => 'view_documents', 'feature' => 'documents']);

$router->get('/notifications', [NotificationController::class, 'index'], ['auth' => true]);
$router->post('/notifications/resolve', [NotificationController::class, 'resolve'], ['auth' => true]);

$router->get('/leave', [LeaveController::class, 'index'], ['auth' => true, 'permission' => 'request_leave', 'feature' => 'leave']);
$router->post('/leave/request', [LeaveController::class, 'request'], ['auth' => true, 'permission' => 'request_leave', 'feature' => 'leave']);
$router->post('/leave/types', [LeaveController::class, 'createType'], ['auth' => true, 'permission' => 'manage_leave', 'feature' => 'leave']);
$router->post('/leave/approve', [LeaveController::class, 'approve'], ['auth' => true, 'permission' => 'approve_leave', 'feature' => 'leave']);
$router->post('/leave/automation', [LeaveController::class, 'saveAutomation'], ['auth' => true, 'permission' => 'manage_leave', 'feature' => 'leave']);

$router->get('/expenses', [ExpenseController::class, 'index'], ['auth' => true, 'permission' => 'request_expenses', 'feature' => 'expenses']);
$router->post('/expenses', [ExpenseController::class, 'store'], ['auth' => true, 'permission' => 'request_expenses', 'feature' => 'expenses']);
$router->post('/expenses/approve', [ExpenseController::class, 'approve'], ['auth' => true, 'permission' => 'approve_expenses', 'feature' => 'expenses']);
$router->post('/expenses/policies', [ExpenseController::class, 'createPolicy'], ['auth' => true, 'permission' => 'manage_expenses', 'feature' => 'expenses']);

$router->get('/performance', [PerformanceController::class, 'index'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'performance']);
$router->post('/performance/goals', [PerformanceController::class, 'storeGoal'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'performance']);
$router->post('/performance/cycles', [PerformanceController::class, 'storeCycle'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'performance']);
$router->post('/performance/appraisals', [PerformanceController::class, 'storeAppraisal'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'performance']);
$router->post('/performance/company-goals', [PerformanceController::class, 'storeCompanyGoal'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'performance']);
$router->post('/performance/deliverables', [PerformanceController::class, 'storeDeliverable'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'performance']);
$router->post('/performance/deliverables/status', [PerformanceController::class, 'updateDeliverable'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'performance']);
$router->post('/performance/one-to-ones', [PerformanceController::class, 'storeOneToOne'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'performance']);
$router->post('/performance/one-to-ones/complete', [PerformanceController::class, 'completeOneToOne'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'performance']);

$router->post('/people-operations/reviews', [PeopleOperationsController::class, 'updateReview'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->get('/people-operations', [PeopleOperationsController::class, 'index'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'workflows']);
$router->post('/people-operations/sickness', [PeopleOperationsController::class, 'recordSickness'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->post('/people-operations/sickness/return', [PeopleOperationsController::class, 'completeReturnToWork'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->post('/people-operations/workflows', [PeopleOperationsController::class, 'createWorkflow'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->post('/people-operations/workflows/assign', [PeopleOperationsController::class, 'assignWorkflow'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->post('/people-operations/tasks/status', [PeopleOperationsController::class, 'updateTask'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'workflows']);
$router->post('/people-operations/custom-fields', [PeopleOperationsController::class, 'createCustomField'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);
$router->post('/people-operations/custom-fields/value', [PeopleOperationsController::class, 'saveCustomValue'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'workflows']);

$router->get('/engagement', [EngagementController::class, 'index'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'surveys']);
$router->post('/engagement/surveys', [EngagementController::class, 'createSurvey'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'surveys']);
$router->post('/engagement/respond', [EngagementController::class, 'respond'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'surveys']);
$router->post('/engagement/posts', [EngagementController::class, 'createPost'], ['auth' => true, 'permission' => 'self_appraisal', 'feature' => 'surveys']);
$router->post('/engagement/posts/status', [EngagementController::class, 'updatePost'], ['auth' => true, 'permission' => 'manage_performance', 'feature' => 'surveys']);

$router->get('/scheduling', [SchedulingController::class, 'index'], ['auth' => true, 'permission' => 'view_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/projects', [SchedulingController::class, 'createProject'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/pay-rates', [SchedulingController::class, 'createPayRate'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/templates', [SchedulingController::class, 'createTemplate'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/shifts', [SchedulingController::class, 'createShift'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/swaps', [SchedulingController::class, 'requestSwap'], ['auth' => true, 'permission' => 'view_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/swaps/decide', [SchedulingController::class, 'decideSwap'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/time', [SchedulingController::class, 'logTime'], ['auth' => true, 'permission' => 'view_attendance', 'feature' => 'scheduling']);
$router->post('/scheduling/time/decide', [SchedulingController::class, 'decideTime'], ['auth' => true, 'permission' => 'correct_attendance', 'feature' => 'scheduling']);

$router->post('/safety/reviews', [SafetyController::class, 'updateReview'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'safety']);
$router->get('/safety', [SafetyController::class, 'index'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'safety']);
$router->post('/safety/risks', [SafetyController::class, 'createRisk'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'safety']);
$router->post('/safety/events', [SafetyController::class, 'reportEvent'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'safety']);
$router->post('/safety/certifications', [SafetyController::class, 'addCertification'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'safety']);
$router->post('/safety/roles', [SafetyController::class, 'addRole'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'safety']);
$router->post('/safety/checks', [SafetyController::class, 'createCheck'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'safety']);
$router->post('/safety/checks/complete', [SafetyController::class, 'completeCheck'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'safety']);

$router->get('/learning', [LearningController::class, 'index'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'learning']);
$router->post('/learning/courses', [LearningController::class, 'createCourse'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'learning']);
$router->post('/learning/playlists', [LearningController::class, 'createPlaylist'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'learning']);
$router->post('/learning/assignments', [LearningController::class, 'assignCourse'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'learning']);
$router->post('/learning/progress', [LearningController::class, 'updateProgress'], ['auth' => true, 'permission' => 'view_own_profile', 'feature' => 'learning']);

$router->get('/recruitment', [RecruitmentController::class, 'index'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'recruitment']);
$router->post('/recruitment/vacancies', [RecruitmentController::class, 'createVacancy'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'recruitment']);
$router->post('/recruitment/candidates', [RecruitmentController::class, 'addCandidate'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'recruitment']);
$router->post('/recruitment/candidates/status', [RecruitmentController::class, 'updateCandidate'], ['auth' => true, 'permission' => 'manage_employees', 'feature' => 'recruitment']);

$router->get('/integrations', [IntegrationController::class, 'index'], ['auth' => true, 'permission' => 'manage_settings', 'feature' => 'integrations']);
$router->post('/integrations/api-tokens', [IntegrationController::class, 'createToken'], ['auth' => true, 'permission' => 'manage_settings', 'feature' => 'integrations']);
$router->post('/integrations/api-tokens/revoke', [IntegrationController::class, 'revokeToken'], ['auth' => true, 'permission' => 'manage_settings', 'feature' => 'integrations']);
$router->get('/api/v1/me', [ApiController::class, 'me'], ['feature' => 'api']);
$router->get('/api/v1/employees', [ApiController::class, 'employees'], ['feature' => 'api']);
$router->get('/api/v1/attendance', [ApiController::class, 'attendance'], ['feature' => 'api']);
$router->get('/api/v1/leave', [ApiController::class, 'leave'], ['feature' => 'api']);

$router->get('/payroll', [PayrollController::class, 'index'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->post('/payroll/periods', [PayrollController::class, 'storePeriod'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->post('/payroll/approval-policy', [PayrollController::class, 'approvalPolicy'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->post('/payroll/run', [PayrollController::class, 'run'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->post('/payroll/runs/publish', [PayrollController::class, 'publish'], ['auth' => true, 'permission' => 'manage_payroll', 'feature' => 'payroll']);
$router->get('/payroll/payslip/{id}', [PayrollController::class, 'payslip'], ['auth' => true, 'permission' => 'view_payslips', 'feature' => 'payroll']);

$router->get('/reports', [ReportController::class, 'index'], ['auth' => true, 'permission' => 'view_reports', 'feature' => 'reports']);
$router->get('/reports/export', [ReportController::class, 'export'], ['auth' => true, 'permission' => 'view_reports', 'feature' => 'reports']);

$router->get('/settings', [SettingsController::class, 'index'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/company', [SettingsController::class, 'saveCompany'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/master-data', [SettingsController::class, 'saveMasterData'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/notifications', [SettingsController::class, 'saveNotifications'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/theme', [SettingsController::class, 'saveTheme'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/smtp', [SettingsController::class, 'saveSmtp'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/update/check', [SettingsController::class, 'checkSoftwareUpdate'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/settings/update/apply', [SettingsController::class, 'applySoftwareUpdate'], ['auth' => true, 'permission' => 'manage_settings']);
$router->get('/feature-control', [SettingsController::class, 'features'], ['auth' => true, 'permission' => 'manage_settings']);
$router->post('/feature-control', [SettingsController::class, 'saveFeatures'], ['auth' => true, 'permission' => 'manage_settings']);
