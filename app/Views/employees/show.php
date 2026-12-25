<?php
$disabled = !empty($canEditEmployee) ? '' : 'disabled';
$payrollDisabled = !empty($canEditPayroll) ? '' : 'disabled';
$personalAction = $ownProfile ? url('self-service/personal') : url('employees/' . $employee['id'] . '/personal');
$canViewSensitivePersonal = !empty($canViewSensitivePersonal);
$canViewPayrollDetails = !empty($canViewPayrollDetails);
$canViewActivityLog = !empty($canViewActivityLog);
$tabs = ['work' => 'Work', 'resume' => 'Resume', 'personal' => 'Personal', 'payroll' => 'Payroll', 'documents' => 'Documents', 'activity' => 'Activity log', 'settings' => 'Settings'];
if (!$canViewActivityLog) {
    unset($tabs['activity']);
}
$countryOptions = $countries ?? [];
$maritalOptions = $maritalStatuses ?? [];
$visibilityLabels = [
    'employee' => 'Employee and HR',
    'manager' => 'Manager and HR',
    'hr_admin' => 'HR only',
    'payroll' => 'Payroll and HR',
    'admin_only' => 'Company admins only',
];
$isMarried = ($details['personal']['marital_status'] ?? '') === 'Married or in a civil partnership';
$renderOptions = static function (array $options, ?string $selected, string $empty = 'Select'): string {
    $html = '<option value="">' . e($empty) . '</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . e((string) $value) . '" ' . ((string) $selected === (string) $value ? 'selected' : '') . '>' . e((string) $label) . '</option>';
    }
    return $html;
};
?>
<div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1"><?= e($employee['legal_name']) ?></h1>
        <p class="text-secondary mb-0"><?= e($employee['employee_number']) ?> · <?= e($employee['department_name'] ?? 'No department') ?> · <?= e(ucfirst($employee['employment_status'])) ?></p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url($ownProfile ? 'dashboard' : 'employees?' . ($_SESSION['employee_directory'] ?? ''))) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to <?= $ownProfile ? 'dashboard' : 'employees' ?></a>
        <?php if ($canEditEmployee): ?><a class="btn btn-outline-secondary" href="<?= url('right-to-work?employee_id=' . $employee['id']) ?>"><i class="bi bi-person-check" aria-hidden="true"></i> Right to work</a><?php endif; ?>
        <?php if (!$ownProfile && !empty($canUploadForProfile)): ?><a class="btn btn-primary" href="<?= url('documents?employee_id=' . $employee['id']) ?>"><i class="bi bi-upload" aria-hidden="true"></i> Upload document</a><?php endif; ?>
    </div>
</div>

<?php if ($ownProfile): ?>
<section class="panel mb-4" aria-labelledby="self-rtw-heading">
    <h2 class="h5" id="self-rtw-heading">Right to work</h2>
    <?php if (!empty($rtwReminder['sent_at']) && (empty($rtwLatest['created_at']) || $rtwReminder['sent_at'] > $rtwLatest['created_at'])): ?>
        <p class="alert alert-warning">HR requested a new share code on <?= e($rtwReminder['sent_at']) ?>. Enter it below after generating a W-prefixed code.</p>
    <?php endif; ?>
    <p class="text-secondary">Last check: <?= e($rtwLatest['checked_at'] ?? 'Not yet checked') ?><?php if (!empty($rtwLatest['status'])): ?> · <?= e(ucwords(str_replace('_', ' ', $rtwLatest['status']))) ?><?php endif; ?>.</p>
    <?php if (!empty($rtwLatest['pdf_path'])): ?><p><a href="<?= url('right-to-work/pdf/' . $rtwLatest['id']) ?>">Download my check PDF</a></p><?php elseif (!empty($rtwLatest['evidence_document_id'])): ?><p><a href="<?= url('documents/download?id=' . $rtwLatest['evidence_document_id']) ?>">Download my manual evidence</a></p><?php endif; ?>
    <?php if (App\Support\FeatureRegistry::enabled('rtw_automated')): ?>
        <form method="post" action="<?= url('right-to-work/submit') ?>" class="row g-3">
            <?= csrf_field() ?><input type="hidden" name="own_submission" value="1"><input type="hidden" name="check_type" value="rtw">
            <div class="col-md-4"><label class="form-label" for="self-rtw-code">New W-prefixed share code</label><input class="form-control text-uppercase" id="self-rtw-code" name="share_code" maxlength="11" minlength="8" pattern="[Ww][A-Za-z0-9]{7,10}" data-share-code-prefix="W" data-share-code-error="self-rtw-code-error" autocomplete="off" aria-describedby="self-rtw-code-help self-rtw-code-error" required><div class="form-text" id="self-rtw-code-help">8-11 letters and numbers, beginning with W. Do not send your code by email.</div><div class="invalid-feedback" id="self-rtw-code-error" aria-live="polite"></div></div>
            <div class="col-md-4"><label class="form-label" for="self-rtw-issued">Date code was generated</label><input class="form-control" id="self-rtw-issued" type="date" name="code_issued_on" min="<?= date('Y-m-d', strtotime('-90 days')) ?>" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
            <div class="col-12"><button class="btn btn-primary">Submit new share code</button></div>
        </form>
    <?php else: ?>
        <p class="mb-0">Share-code submissions are paused. Contact HR for a manual document check.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel">
    <ul class="nav nav-tabs" role="tablist">
        <?php foreach ($tabs as $key => $label): ?>
            <li class="nav-item" role="presentation"><button class="nav-link <?= $key === 'work' ? 'active' : '' ?>" id="<?= $key ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= $key ?>" type="button" role="tab" aria-controls="<?= $key ?>" aria-selected="<?= $key === 'work' ? 'true' : 'false' ?>"><?= e($label) ?></button></li>
        <?php endforeach; ?>
    </ul>

    <div class="tab-content pt-4">
        <div class="tab-pane fade show active" id="work" role="tabpanel" aria-labelledby="work-tab" tabindex="0">
            <form method="post" action="<?= url('employees/' . $employee['id'] . '/work') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-4"><label class="form-label">Legal name</label><input class="form-control" name="legal_name" value="<?= e($employee['legal_name']) ?>" <?= $disabled ?>></div>
                <div class="col-md-4"><label class="form-label">Work email</label><input class="form-control" type="email" name="work_email" value="<?= e($employee['work_email']) ?>" <?= $disabled ?>></div>
                <div class="col-md-4"><label class="form-label">Work phone</label><input class="form-control" name="work_phone" value="<?= e($employee['work_phone']) ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Department</label><select class="form-select" name="department_id" <?= $disabled ?>><option value="">None</option><?php foreach ($departments as $row): ?><option value="<?= e($row['id']) ?>" <?= (int)$employee['department_id'] === (int)$row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Branch</label><select class="form-select" name="branch_id" <?= $disabled ?>><option value="">None</option><?php foreach ($branches as $row): ?><option value="<?= e($row['id']) ?>" <?= (int)$employee['branch_id'] === (int)$row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Designation</label><select class="form-select" name="designation_id" <?= $disabled ?>><option value="">None</option><?php foreach ($designations as $row): ?><option value="<?= e($row['id']) ?>" <?= (int)$employee['designation_id'] === (int)$row['id'] ? 'selected' : '' ?>><?= e($row['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Manager</label><select class="form-select" name="manager_id" <?= $disabled ?>><option value="">None</option><?php foreach ($managers as $row): if ((int)$row['id'] === (int)$employee['id']) continue; ?><option value="<?= e($row['id']) ?>" <?= (int)$employee['manager_id'] === (int)$row['id'] ? 'selected' : '' ?>><?= e($row['legal_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Employment type</label><input class="form-control" name="employment_type" value="<?= e($employee['employment_type']) ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Joining date</label><input class="form-control" type="date" name="joining_date" value="<?= e($employee['joining_date']) ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Employment status</label><select class="form-select" name="employment_status" <?= $disabled ?>><?php foreach (['active','onboarding','probation','suspended','resigned','terminated','inactive'] as $status): ?><option value="<?= $status ?>" <?= $employee['employment_status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Onboarding status</label><input class="form-control" name="onboarding_status" value="<?= e($employee['onboarding_status']) ?>" <?= $disabled ?>></div>
                <?php if (!empty($canEditEmployee)): ?>
                <div class="col-12">
                    <label class="form-label" for="employment-reason">Reason for changing identity or access</label>
                    <input class="form-control" id="employment-reason" name="change_reason" maxlength="255" aria-describedby="employment-help">
                    <div class="form-text" id="employment-help">Required when changing a legal name or work email, suspending access or recording an exit. Use a reference without sensitive details. Suspension disables sign-in. Exit also removes roles. Open reviews transfer to the acting administrator or return to the queue.</div>
                </div>
                <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save employment details</button></div><?php endif; ?>
            </form>
        </div>

        <div class="tab-pane fade" id="resume" role="tabpanel" aria-labelledby="resume-tab" tabindex="0">
            <?php if ($canViewSensitivePersonal): ?>
            <form method="post" action="<?= $personalAction ?>" class="row g-3">
                <?= csrf_field() ?>
                <input type="hidden" name="resume_only" value="1">
                <?php foreach (['career_summary' => 'Career summary', 'work_history' => 'Employment history', 'skills' => 'Skills and qualifications'] as $key => $label): ?>
                    <div class="col-12">
                        <label class="form-label" for="resume-<?= $key ?>"><?= e($label) ?></label>
                        <textarea class="form-control" rows="3" maxlength="4000" id="resume-<?= $key ?>" name="<?= $key ?>" <?= $disabled ?>><?= e($details['resume'][$key] ?? '') ?></textarea>
                    </div>
                <?php endforeach; ?>
                <h2 class="h5">Education</h2>
                <div class="col-md-4"><label class="form-label">Certificate level</label><input class="form-control" name="certificate_level" value="<?= e($details['education']['certificate_level'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-4"><label class="form-label">Field of study</label><input class="form-control" name="field_of_study" value="<?= e($details['education']['field_of_study'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-4"><label class="form-label">Institution</label><input class="form-control" name="institution" value="<?= e($details['education']['institution'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Graduation year</label><input class="form-control" name="graduation_year" value="<?= e($details['education']['graduation_year'] ?? '') ?>" <?= $disabled ?>></div>
                <?php if (!empty($canEditEmployee)): ?><div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save resume</button></div><?php endif; ?>
            </form>
            <?php else: ?><p>Resume details are private to the employee and HR.</p><?php endif; ?>
        </div>

        <div class="tab-pane fade" id="personal" role="tabpanel" aria-labelledby="personal-tab" tabindex="0">
            <?php if (!$canViewSensitivePersonal): ?>
                <?php partial('empty_state', ['icon' => 'bi-shield-lock', 'title' => 'Personal details are restricted', 'message' => 'Sensitive personal, contact, and immigration fields require HR access.']); ?>
            <?php else: ?>
            <form method="post" action="<?= $personalAction ?>" class="row g-3">
                <?= csrf_field() ?>
                <h2 class="h6 mt-2">Personal information</h2>
                <div class="col-md-3"><label class="form-label">Birthday</label><input class="form-control" type="date" name="birthday" value="<?= e($details['personal']['birthday'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="show_birthday" value="1" <?= !empty($details['personal']['show_birthday']) ? 'checked' : '' ?>> <span class="form-check-label">Show birthday</span></label></div>
                <div class="col-md-3"><label class="form-label">Place of birth</label><input class="form-control" name="place_of_birth" value="<?= e($details['personal']['place_of_birth'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Country of birth</label><select class="form-select" name="country_of_birth" <?= $disabled ?>><?= $renderOptions($countryOptions, $details['personal']['country_of_birth'] ?? null, 'Not specified') ?></select></div>
                <div class="col-md-3"><label class="form-label">Gender</label><input class="form-control" name="gender" value="<?= e($details['personal']['gender'] ?? '') ?>" <?= $disabled ?>></div>

                <h2 class="h6 mt-4">Personal contact</h2>
                <div class="col-md-4"><label class="form-label">Personal email</label><input class="form-control" type="email" name="personal_email" value="<?= e($details['contact']['personal_email'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Personal phone</label><input class="form-control" name="personal_phone" value="<?= e($details['contact']['personal_phone'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Bank account reference</label><input class="form-control" name="bank_account_reference" value="<?= e($details['contact']['bank_account_reference'] ?? '') ?>" <?= $disabled ?>></div>

                <h2 class="h6 mt-4">Emergency contact</h2>
                <div class="col-md-4"><label class="form-label">Contact name</label><input class="form-control" name="emergency_contact_name" value="<?= e($details['contact']['emergency_contact_name'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Contact phone</label><input class="form-control" name="emergency_contact_phone" value="<?= e($details['contact']['emergency_contact_phone'] ?? '') ?>"></div>
                <div class="col-md-4"><label class="form-label">Relationship</label><input class="form-control" name="emergency_contact_relationship" value="<?= e($details['contact']['emergency_contact_relationship'] ?? '') ?>"></div>

                <h2 class="h6 mt-4">Citizenship and identification</h2>
                <div class="col-md-3"><label class="form-label">Nationality</label><select class="form-select" name="nationality" <?= $disabled ?>><?= $renderOptions($countryOptions, $details['immigration']['nationality'] ?? null, 'Not specified') ?></select></div>
                <div class="col-md-3"><label class="form-label">Identification number</label><input class="form-control" name="identification_number" value="<?= e($details['immigration']['identification_number'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">SSN / NI number</label><input class="form-control" name="social_security_number" value="<?= e($details['immigration']['social_security_number'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Passport number</label><input class="form-control" name="passport_number" value="<?= e($details['immigration']['passport_number'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Passport expiry</label><input class="form-control" type="date" name="passport_expiry_date" value="<?= e($details['immigration']['passport_expiry_date'] ?? '') ?>" <?= $disabled ?>></div>

                <h2 class="h6 mt-4">Home address</h2>
                <div class="col-md-6"><label class="form-label">Address line 1</label><input class="form-control" name="address_line1" value="<?= e($details['address']['address_line1'] ?? '') ?>"></div>
                <div class="col-md-6"><label class="form-label">Address line 2</label><input class="form-control" name="address_line2" value="<?= e($details['address']['address_line2'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">City</label><input class="form-control" name="city" value="<?= e($details['address']['city'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">State / county</label><input class="form-control" name="state_county" value="<?= e($details['address']['state_county'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">Postcode</label><input class="form-control" name="postcode" value="<?= e($details['address']['postcode'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">Country</label><select class="form-select" name="country"><?= $renderOptions($countryOptions, $details['address']['country'] ?? null, 'Select country') ?></select></div>
                <div class="col-md-3"><label class="form-label">Home-work distance</label><input class="form-control" name="home_work_distance" value="<?= e($details['address']['home_work_distance'] ?? '') ?>"></div>

                <h2 class="h6 mt-4">Family</h2>
                <div class="col-md-4"><label class="form-label">Marital status</label><select class="form-select" name="marital_status" data-marital-status <?= $disabled ?>><?= $renderOptions($maritalOptions, $details['personal']['marital_status'] ?? null, 'Not specified') ?></select></div>
                <div class="col-12 <?= $isMarried ? '' : 'd-none' ?>" data-married-details>
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label">Spouse / civil partner legal name</label><input class="form-control" name="spouse_legal_name" value="<?= e($details['personal']['spouse_legal_name'] ?? '') ?>" <?= $disabled ?>></div>
                        <div class="col-md-4"><label class="form-label">Spouse / civil partner birthdate</label><input class="form-control" type="date" name="spouse_birthdate" value="<?= e($details['personal']['spouse_birthdate'] ?? '') ?>" <?= $disabled ?>></div>
                        <div class="col-md-4"><label class="form-label">Dependants information</label><textarea class="form-control" name="dependent_children" <?= $disabled ?>><?= e($details['personal']['dependent_children'] ?? '') ?></textarea></div>
                    </div>
                </div>

                <h2 class="h6 mt-4">Visa and work permit</h2>
                <div class="col-md-3"><label class="form-label">Visa number</label><input class="form-control" name="visa_number" value="<?= e($details['immigration']['visa_number'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Work permit number</label><input class="form-control" name="work_permit_number" value="<?= e($details['immigration']['work_permit_number'] ?? '') ?>" <?= $disabled ?>></div>
                <div class="col-md-3"><label class="form-label">Work permit expiry</label><input class="form-control" type="date" name="work_permit_expiry_date" value="<?= e($details['immigration']['work_permit_expiry_date'] ?? '') ?>" <?= $disabled ?>></div>
                <?php if ($ownProfile || !empty($canEditEmployee)): ?><div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save personal details</button></div><?php endif; ?>
            </form>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="payroll" role="tabpanel" aria-labelledby="payroll-tab" tabindex="0">
            <?php if (!$canViewPayrollDetails): ?>
                <?php partial('empty_state', ['icon' => 'bi-shield-lock', 'title' => 'Payroll details are restricted', 'message' => 'Salary, tax, and bank fields require payroll access.']); ?>
            <?php else: ?>
            <form method="post" action="<?= url('employees/' . $employee['id'] . '/payroll') ?>" class="row g-3">
                <?= csrf_field() ?>
                <h2 class="h6 mt-2">Contract details</h2>
                <div class="col-md-3"><label class="form-label">Contract status</label><input class="form-control" name="contract_status" value="<?= e($details['payroll']['contract_status'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Wage</label><input class="form-control" name="wage" value="<?= e($details['payroll']['wage'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Employee type</label><input class="form-control" name="employee_type" value="<?= e($details['payroll']['employee_type'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Contract type</label><input class="form-control" name="contract_type" value="<?= e($details['payroll']['contract_type'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Pay category</label><input class="form-control" name="pay_category" value="<?= e($details['payroll']['pay_category'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <h2 class="h6 mt-4">Pay schedule</h2>
                <div class="col-md-3"><label class="form-label">Working hours</label><input class="form-control" name="working_hours" value="<?= e($details['payroll']['working_hours'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Work schedule</label><input class="form-control" name="work_schedule" value="<?= e($details['payroll']['work_schedule'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Pay frequency</label><select class="form-select" name="pay_frequency" <?= $payrollDisabled ?>><?php foreach (['weekly' => 'Weekly', 'biweekly' => 'Every two weeks', 'semimonthly' => 'Twice a month', 'monthly' => 'Monthly'] as $value => $label): ?><option value="<?= e($value) ?>" <?= ($details['payroll']['pay_frequency'] ?? 'monthly') === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                <h2 class="h6 mt-4">Salary and tax</h2>
                <div class="col-md-3"><label class="form-label">Salary structure</label><input class="form-control" name="salary_structure" value="<?= e($details['payroll']['salary_structure'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">Tax code</label><input class="form-control" name="tax_code" value="<?= e($details['payroll']['tax_code'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-3"><label class="form-label">NI / SS number</label><input class="form-control" name="social_security_number" value="<?= e($details['payroll']['social_security_number'] ?? '') ?>" <?= $payrollDisabled ?>></div>
                <div class="col-md-6"><label class="form-label">Bank payment details</label><textarea class="form-control" name="bank_payment_details" <?= $payrollDisabled ?>><?= e($details['payroll']['bank_payment_details'] ?? '') ?></textarea></div>
                <div class="col-md-6"><label class="form-label">Pension / benefits</label><textarea class="form-control" name="pension_benefits_information" <?= $payrollDisabled ?>><?= e($details['payroll']['pension_benefits_information'] ?? '') ?></textarea></div>
                <?php if (!empty($canEditPayroll)): ?><div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save payroll details</button></div><?php endif; ?>
            </form>
            <?php if ($ownProfile && App\Support\FeatureRegistry::enabled('payroll') && can('view_payslips')): ?>
                <h2 class="h6 mt-4">Published payslips</h2>
                <?php partial('data_table', [
                    'caption' => 'My published payslips',
                    'rows' => $payslips ?? [],
                    'empty' => ['icon' => 'bi-file-earmark-text', 'title' => 'No published payslips', 'message' => 'Payslips appear here after payroll publishes a reviewed run.'],
                    'columns' => [
                        ['label' => 'Period', 'key' => 'period_name'],
                        ['label' => 'Pay date', 'key' => 'pay_date'],
                        ['label' => 'Status', 'key' => 'status'],
                        ['label' => 'Net pay', 'key' => 'net_pay'],
                        ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($slip) => '<a class="btn btn-sm btn-outline-primary" href="' . e(url('payroll/payslip/' . $slip['id'])) . '">Open payslip</a>'],
                    ],
                ]); ?>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade" id="documents" role="tabpanel" aria-labelledby="documents-tab" tabindex="0">
            <?php if (!empty($canUploadForProfile)): ?>
                <form method="post" action="<?= url('documents') ?>" enctype="multipart/form-data" class="row g-3 mb-4">
                    <?= csrf_field() ?><input type="hidden" name="employee_id" value="<?= e($employee['id']) ?>">
                    <div class="col-md-3"><label class="form-label">Document type</label><select class="form-select" name="document_type_id" required><?php foreach ($documentTypes as $type): ?><option value="<?= e($type['id']) ?>"><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-3"><label class="form-label">Issue date</label><input class="form-control" type="date" name="issue_date"></div>
                    <div class="col-md-3"><label class="form-label">Expiry date</label><input class="form-control" type="date" name="expiry_date"></div>
                    <div class="col-md-3"><label class="form-label">Who can view it?</label><select class="form-select" name="visibility"><?php foreach (($visibilityOptions ?? ['employee']) as $visibility): ?><option value="<?= e($visibility) ?>"><?= e($visibilityLabels[$visibility] ?? ucwords(str_replace('_', ' ', $visibility))) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-9"><label class="form-label">Document file</label><input class="form-control" type="file" name="document" accept="image/png,image/jpeg,image/webp,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required><div class="form-text">Accepted formats: PNG, JPG, WebP, PDF, DOC, or DOCX.</div></div>
                    <div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="bi bi-upload" aria-hidden="true"></i> Upload document</button></div>
                </form>
            <?php endif; ?>
            <?php partial('data_table', [
                'caption' => 'Employee documents',
                'rows' => $documents,
                'empty' => [
                    'icon' => 'bi-file-earmark-lock',
                    'title' => 'No documents uploaded',
                    'message' => 'Employee documents and expiry reminders will appear here.',
                ],
                'columns' => [
                    ['label' => 'Type', 'key' => 'document_type'],
                    ['label' => 'File', 'key' => 'original_file_name'],
                    ['label' => 'Issue', 'key' => 'issue_date'],
                    ['label' => 'Expiry', 'render' => function ($doc) {
                        $badge = '';
                        if ($doc['expiry_date'] && $doc['expiry_date'] < date('Y-m-d')) {
                            $badge = ' <span class="badge text-bg-danger">Expired</span>';
                        } elseif ($doc['expiry_date'] && $doc['expiry_date'] <= date('Y-m-d', strtotime('+30 days'))) {
                            $badge = ' <span class="badge text-bg-warning">Soon</span>';
                        }
                        return e($doc['expiry_date']) . $badge;
                    }],
                    ['label' => 'Visible to', 'render' => fn ($doc) => e($visibilityLabels[$doc['visibility']] ?? ucwords(str_replace('_', ' ', $doc['visibility'])))],
                    ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => fn ($doc) => '<a class="btn btn-sm btn-outline-primary" aria-label="Download ' . e($doc['document_type']) . ' document" href="' . e(url('documents/download?id=' . $doc['id'])) . '"><i class="bi bi-download" aria-hidden="true"></i></a>'],
                ],
            ]); ?>
        </div>

        <?php if ($canViewActivityLog): ?>
        <div class="tab-pane fade" id="activity" role="tabpanel" aria-labelledby="activity-tab" tabindex="0">
            <?php if (!$activity): ?>
                <?php partial('empty_state', ['icon' => 'bi-activity', 'title' => 'No activity yet', 'message' => 'Tracked changes and approvals will appear here.']); ?>
            <?php else: ?>
            <div class="timeline">
                <?php foreach ($activity as $log): ?>
                    <div class="timeline-item">
                        <strong><?= e(ucwords(str_replace('_', ' ', $log['action_type']))) ?></strong>
                        <span><?= e(ucwords(str_replace('_', ' ', (string) ($log['field_name'] ?? '')))) ?></span>
                        <?php if ($log['field_name']): ?><div class="text-secondary small"><?= e($log['old_value'] ?? 'Not set') ?> → <?= e($log['new_value'] ?? 'Not set') ?></div><?php endif; ?>
                        <?php if ($log['note']): ?><div class="small"><?= e($log['note']) ?></div><?php endif; ?>
                        <time><?= e($log['created_at']) ?></time>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="tab-pane fade" id="settings" role="tabpanel" aria-labelledby="settings-tab" tabindex="0">
            <?php if (!$ownProfile && can('manage_users') && (int) $employee['user_id'] !== (int) \App\Core\Auth::user()['id']): ?>
                <form method="post" action="<?= url('employees/' . $employee['id'] . '/settings') ?>" class="row g-3">
                    <?= csrf_field() ?>
                    <div class="col-md-4"><label class="form-label">Login email</label><input class="form-control" type="email" name="email" value="<?= e($employee['user_email'] ?? $employee['work_email']) ?>"></div>
                    <div class="col-md-3"><label class="form-label">Login status</label><select class="form-select" name="status"><option value="active">Active</option><option value="inactive" <?= ($employee['user_status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option><option value="locked" <?= ($employee['user_status'] ?? '') === 'locked' ? 'selected' : '' ?>>Locked</option></select></div>
                    <?php if ($employee['user_id'] && \App\Core\Auth::hasRole('company_admin')): ?>
                        <label><input type="checkbox" name="confirm_recovery" value="1"> I verified the account holder and authorise changing the login email for recovery.</label>
                    <?php endif; ?>
                    <div class="col-md-5"><label class="form-label">New password <span class="text-secondary">(optional)</span></label><input class="form-control" type="password" name="password" autocomplete="new-password"><div class="form-text">Leave blank to keep the current password.</div></div>
                    <div class="col-12"><label class="form-label">Roles</label><div class="d-flex flex-wrap gap-3"><?php foreach ($roles as $role): ?><label class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="<?= e($role['id']) ?>" <?= in_array($role['id'], $userRoles) ? 'checked' : '' ?>> <span class="form-check-label"><?= e($role['name']) ?></span></label><?php endforeach; ?></div></div>
                    <div class="col-12"><button class="btn btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Save login and roles</button></div>
                </form>
            <?php else: ?>
                <p class="text-secondary mb-0">Account settings are managed by HR.</p>
            <?php endif; ?>
        </div>
    </div>
</section>
