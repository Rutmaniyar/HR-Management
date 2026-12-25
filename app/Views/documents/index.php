<?php
$visibilityLabels = [
    'employee' => 'Employee and HR',
    'manager' => 'Manager and HR',
    'hr_admin' => 'HR only',
    'payroll' => 'Payroll and HR',
    'admin_only' => 'Company admins only',
];
partial('page_header', ['title' => 'Documents', 'subtitle' => 'Manage employee files, publish company documents, and track acknowledgements']);
?>

<?php if (can('manage_documents')): ?>
<section class="panel mb-4">
    <h2 class="h5">Publish company document</h2>
    <form method="post" action="<?= url('documents/company') ?>" enctype="multipart/form-data" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-12">
            <label class="form-label" for="company-document-replaces">Publication</label>
            <select class="form-select" id="company-document-replaces" name="replaces_id" aria-describedby="revision-help">
                <option value="0">New document</option>
                <?php foreach ($companyDocuments as $current): ?>
                    <?php if ($current['status'] === 'published'): ?>
                        <option value="<?= (int) $current['id'] ?>">Replace <?= e($current['title']) ?> <?= e($current['version'] ?? '') ?> (#<?= (int) $current['id'] ?>)</option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <div id="revision-help" class="form-text">Enter a new version when replacing a document. The previous copy and its signatures stay archived. Anyone required to sign must sign the new copy.</div>
        </div>
        <div class="col-md-4"><label class="form-label" for="company-document-title">Title</label><input class="form-control" id="company-document-title" name="title" maxlength="190" required></div>
        <div class="col-md-3"><label class="form-label" for="company-document-category">Category</label><input class="form-control" id="company-document-category" name="category" maxlength="120" placeholder="Policy"></div>
        <div class="col-md-2"><label class="form-label" for="company-document-version">Version</label><input class="form-control" id="company-document-version" name="version" maxlength="40" placeholder="1.0"></div>
        <div class="col-md-3"><label class="form-label" for="company-document-file">Document file</label><input class="form-control" id="company-document-file" type="file" name="document" accept="image/png,image/jpeg,image/webp,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" id="company-document-ack" type="checkbox" name="requires_acknowledgement" value="1"><label class="form-check-label" for="company-document-ack">Require employees to acknowledge this document with their typed signature</label></div></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-cloud-upload" aria-hidden="true"></i> Publish company document</button></div>
    </form>
</section>
<?php endif; ?>

<section class="panel mb-4">
    <h2 class="h5">Company documents</h2>
    <?php if (!$companyDocuments): ?>
        <?php partial('empty_state', ['icon' => 'bi-buildings', 'title' => 'No company documents', 'message' => can('manage_documents') ? 'Publish policies and shared documents for the organisation.' : 'Published company documents will appear here.']); ?>
    <?php else: ?>
        <?php partial('data_table', [
            'caption' => 'Company documents and acknowledgement status',
            'rows' => $companyDocuments,
            'columns' => [
                ['label' => 'Document', 'render' => static fn ($doc) => e($doc['title']) . '<div class="small text-secondary">' . e($doc['category'] ?: 'General') . ($doc['version'] ? ' · v' . e($doc['version']) : '') . '</div>'],
                ['label' => 'Published', 'key' => 'published_at'],
                ['label' => 'Acknowledgements', 'render' => static fn ($doc) => $doc['requires_acknowledgement'] ? e($doc['acknowledgement_count']) : 'Not required'],
                ['label' => 'My status', 'render' => static function ($doc) {
                    if ($doc['status'] !== 'published') {
                        return '<span class="badge text-bg-light border">' . e(ucfirst($doc['status'])) . '</span>';
                    }
                    if (!$doc['requires_acknowledgement']) {
                        return 'Not required';
                    }
                    return $doc['acknowledged_by_me'] ? '<span class="badge text-bg-success">Acknowledged</span>' : '<span class="badge text-bg-warning">Action needed</span>';
                }],
                ['label' => '', 'srLabel' => 'Company document actions', 'class' => 'text-end', 'render' => static function ($doc) {
                    $html = '<div class="d-flex flex-wrap justify-content-end gap-1"><a class="btn btn-sm btn-outline-primary" href="' . e(url('documents/company/download?id=' . $doc['id'])) . '"><i class="bi bi-download" aria-hidden="true"></i> Download</a>';
                    if ($doc['status'] === 'published' && $doc['requires_acknowledgement'] && !$doc['acknowledged_by_me'] && (int) (current_user()['employee_id'] ?? 0) > 0) {
                        $html .= '<form method="post" action="' . e(url('documents/company/acknowledge')) . '" class="d-flex gap-1">' . csrf_field() . '<input type="hidden" name="id" value="' . e($doc['id']) . '"><label class="visually-hidden" for="signature-' . e($doc['id']) . '">Typed signature for ' . e($doc['title']) . '</label><input class="form-control form-control-sm" id="signature-' . e($doc['id']) . '" name="signature_name" maxlength="190" placeholder="Type your full name" required><button class="btn btn-sm btn-primary" data-confirm="Acknowledge ' . e($doc['title']) . ' with this typed signature? The date and IP address will be recorded.">Acknowledge</button></form>';
                    }
                    return $html . '</div>';
                }],
            ],
        ]); ?>
    <?php endif; ?>
</section>

<?php if (can('upload_documents')): ?>
<section class="panel mb-4">
    <h2 class="h5">Upload employee document</h2>
    <form method="post" action="<?= url('documents') ?>" enctype="multipart/form-data" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label">Employee</label><select class="form-select" name="employee_id" required><?php foreach ($employees as $employee): ?><option value="<?= e($employee['id']) ?>" <?= (int)$employeeId === (int)$employee['id'] ? 'selected' : '' ?>><?= e($employee['legal_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Document type</label><select class="form-select" name="document_type_id" required><?php foreach ($documentTypes as $type): ?><option value="<?= e($type['id']) ?>"><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Who can view this document?</label><select class="form-select" name="visibility"><?php foreach (($visibilityOptions ?? ['employee']) as $visibility): ?><option value="<?= e($visibility) ?>"><?= e($visibilityLabels[$visibility] ?? ucwords(str_replace('_', ' ', $visibility))) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-3"><label class="form-label">Issue date</label><input class="form-control" type="date" name="issue_date"></div>
        <div class="col-md-3"><label class="form-label">Expiry date</label><input class="form-control" type="date" name="expiry_date"></div>
        <div class="col-md-6"><label class="form-label">Document file</label><input class="form-control" type="file" name="document" accept="image/png,image/jpeg,image/webp,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required><div class="form-text">Accepted formats: PNG, JPG, WebP, PDF, DOC, or DOCX.</div></div>
        <div class="col-12"><button class="btn btn-primary"><i class="bi bi-upload" aria-hidden="true"></i> Upload document</button></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <?php partial('data_table', [
        'caption' => 'Employee documents',
        'rows' => $documents,
        'empty' => [
            'icon' => 'bi-file-earmark-lock',
            'title' => 'No documents uploaded',
            'message' => can('upload_documents') ? 'Uploaded employee documents will appear here.' : 'No documents are available to your account.',
        ],
        'columns' => [
            ['label' => 'Employee', 'render' => fn ($doc) => e($doc['legal_name']) . '<div class="small text-secondary">' . e($doc['employee_number']) . '</div>'],
            ['label' => 'Type', 'key' => 'document_type'],
            ['label' => 'File', 'key' => 'original_file_name'],
            ['label' => 'Size', 'render' => fn ($doc) => e(number_format(((int) $doc['file_size']) / 1024, 1)) . ' KB'],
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
            ['label' => '', 'srLabel' => 'Actions', 'class' => 'text-end', 'render' => function ($doc) {
                $html = '<div class="d-inline-flex gap-1"><a class="btn btn-sm btn-outline-primary" aria-label="Download ' . e($doc['original_file_name']) . '" href="' . e(url('documents/download?id=' . $doc['id'])) . '"><i class="bi bi-download" aria-hidden="true"></i></a>';
                if (can('manage_documents')) {
                    $html .= '<form method="post" action="' . e(url('documents/delete')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . e($doc['id']) . '"><input type="hidden" name="reason" value="Deleted from documents page"><button class="btn btn-sm btn-outline-danger" data-hold-delete data-confirm="Delete ' . e($doc['original_file_name']) . '? It will no longer be available in the employee record."><i class="bi bi-trash" aria-hidden="true"></i> Delete</button></form>';
                }
                return $html . '</div>';
            }],
        ],
    ]); ?>
</section>
